<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

use Carbon\Carbon;
use App\Models\User;
use App\Models\OrderDetail;
use App\Models\OrderStatus;


class OrderTrackingController extends Controller
{
    // to fetch the user list for order tracking
    public function user_list()
    {
        // $user_data = User::where('is_admin', 0)->wherenull('deleted_by')->get();
        
        $user_data = User::where('is_admin', '!=', 1) // exclude admins
            ->whereNull('deleted_by')
            ->whereIn('id', function($query) {
                $query->select('user_id')
                      ->from('order_details');
            })
            ->get();

        return view('backend.tracking.user-list', compact('user_data'));
    }

    // top fetch the particular order id details for the specific user
    public function userOrders($id)
    {
        $user = User::findOrFail($id); 
    
        // Fetch only the latest status for each order_id belonging to the user
        $data = OrderStatus::whereIn('id', function ($query) use ($id) {
                $query->selectRaw('MAX(id)')
                    ->from('order_status_details')
                    ->whereIn('order_id', function ($subQuery) use ($id) {
                        $subQuery->select('order_id')
                            ->from('order_details')
                            ->where('user_id', $id);
                    })
                    ->groupBy('order_id');
            })
            ->select('order_id', 'order_status', 'status_updated_at')
            ->get();
    
        // ✅ Fetch unique orders belonging to the user
        $uniqueOrders = OrderStatus::select('order_id')
            ->whereIn('order_id', function ($subQuery) use ($id) {
                $subQuery->select('order_id')
                    ->from('order_details')
                    ->where('user_id', $id);
            })
            ->distinct()
            ->get();
    
        // ✅ Fetch latest status for each order_id
        $latestStatuses = $data->keyBy('order_id');  // Index by order_id for quick lookup
    
        return view('backend.tracking.user-orders', compact('data', 'user', 'uniqueOrders', 'latestStatuses'));
    }
    
    // to update the status of the each respetive orders

    // to fetch and display the oreder details
    // public function orderDetails($order_id)
    // {
    //     // Fetch the order details where order_id matches
    //     $order = OrderDetail::where('order_id', $order_id)->firstOrFail();

    //     // Fetch the complete order tracking history
    //     $orderTracking = DB::table('order_status_details')
    //         ->leftJoin('users', 'order_status_details.status_updated_by', '=', 'users.id') 
    //         ->where('order_status_details.order_id', $order_id)
    //         ->orderBy('order_status_details.status_updated_at', 'asc')
    //         ->select('order_status_details.*', 'users.name as updated_by_name') 
    //         ->get();

    //     // Fetch the latest status update
    //     $orderTrackings = DB::table('order_status_details')
    //         ->leftJoin('users', 'order_status_details.status_updated_by', '=', 'users.id') 
    //         ->where('order_status_details.order_id', $order_id)
    //         ->orderBy('order_status_details.status_updated_at', 'desc')
    //         ->select('order_status_details.*', 'users.name as updated_by_name') 
    //         ->first();

    //     return view('backend.tracking.order-details', compact('order', 'orderTracking', 'orderTrackings'));
    // }




     // to update the status of the each respetive orders
    public function update(Request $request)
    {
        
        // dd($request);
        
        $request->validate([
            'order_id' => 'required|exists:order_details,order_id',
            'order_status' => 'required',
            'delivery_date' => 'nullable|date',
            'remarks' => 'nullable|string|max:500',
        ], [
            'order_id.required' => 'Order ID is required.',
            'order_id.exists' => 'The selected Order ID does not exist in our records.',
            'order_status.required' => 'Please select an order status.',
            'delivery_date.date' => 'Invalid date format. Please select a valid date.',
            'remarks.string' => 'Remarks should be valid text.',
            'remarks.max' => 'Remarks should not exceed 500 characters.',
        ]);
    
        try {
            // Fetch the latest status entry for the given order_id
            $latestOrder = OrderStatus::where('order_id', $request->order_id)
                ->latest('status_updated_at')
                ->first();
    
            // Restriction: If the last status is "Cancelled", do not allow updates
            if ($latestOrder && $latestOrder->order_status === 'Cancelled') {
                return redirect()->back()->with('message', 'This order has been cancelled and cannot be updated.');
            }
    
            // Check if the latest status is the same as the new one
            if ($latestOrder && $latestOrder->order_status === $request->order_status) {
                return redirect()->back()->with('message', 'Similar Status cannot be updated again!');
            }
    
            // Insert new record with user_id from the latest entry
            OrderStatus::create([
                'user_id'          => $latestOrder ? $latestOrder->user_id : (Auth::check() ? Auth::id() : null),
                'order_id'         => $request->order_id,
                'order_status'     => $request->order_status,
                'delivery_date'    => $request->delivery_date ?? ($latestOrder->delivery_date ?? null),
                'order_remarks'    => $request->remarks,
                'status_updated_at'=> now(),
                'status_updated_by' => Auth::guard('admin')->check() ? Auth::guard('admin')->id() : null,

            ]);
    
            // Fetch user_id from order_details using the given order_id
            $userId = OrderDetail::where('order_id', $request->order_id)->value('user_id');
            
            // Fetch mobile number from users table using the retrieved user_id
            $mobile = User::where('id', $userId)->value('phone'); // Assuming 'users' table has 'phone' column

            // dd($mobile);
    
            // Prepare the dynamic message
            $orderId = $request->order_id;
            $orderStatus = $request->order_status;
            $message = "Dear Customer, Your order with ID $orderId has been $orderStatus. Thank you for shopping with us! - Murupp";
    
            // API Credentials for sending SMS
            $accountId = config('services.smscountry.api_key');
            $apiToken = config('services.smscountry.api_token');
            $senderID = config('services.smscountry.sender_id');
            $apiUrl = "https://restapi.smscountry.com/v0.1/Accounts/$accountId/SMSes";
    
            // Send OTP via API (Using the same API for SMS)
            $response = Http::withBasicAuth($accountId, $apiToken)
                ->withHeaders(['Content-Type' => 'application/json'])
                ->post($apiUrl, [
                    "Text" => $message,
                    "Number" => $mobile,
                    "SenderId" => $senderID,
                    "Tool" => "API"
                ]);
    
            $responseData = $response->json();
            // dd($responseData);
            
            // Check response and handle success/failure
            if (isset($responseData['Success']) && strtolower($responseData['Success']) === "true") {
                return redirect()->back()->with('message', 'Status updated successfully and SMS sent!');
            } else {
                return redirect()->back()->with('message', 'Status updated successfully, but SMS sending failed!');
            }
    
        } catch (Exception $e) {
            return redirect()->back()->with('message', 'Something went wrong! ' . $e->getMessage());
        }
    }
    


    public function orderDetails($order_id)
    {
        // Fetch the order details where order_id matches
        $order = OrderDetail::where('order_id', $order_id)->firstOrFail();

        // Fetch the complete order tracking history
        $orderTracking = DB::table('order_status_details')
            ->leftJoin('users', 'order_status_details.status_updated_by', '=', 'users.id')
            ->where('order_status_details.order_id', $order_id)
            ->orderBy('order_status_details.status_updated_at', 'asc')
            ->select('order_status_details.*', 'users.name as updated_by_name')
            ->get();

        // Fetch the latest status update
        $orderTrackings = DB::table('order_status_details')
            ->leftJoin('users', 'order_status_details.status_updated_by', '=', 'users.id')
            ->where('order_status_details.order_id', $order_id)
            ->orderBy('order_status_details.status_updated_at', 'desc')
            ->select('order_status_details.*', 'users.name as updated_by_name')
            ->first();

            $latestStatuses = DB::table('order_status_details')
            ->where('order_id', $order_id)
            ->orderBy('status_updated_at', 'desc')
            ->select('order_id', 'order_status')
            ->get(); // Use get() to return an array of objects
        
        
        // Pass the latestStatuses variable to the view
        return view('backend.tracking.order-details', compact('order', 'orderTracking', 'orderTrackings', 'latestStatuses'));
    }


    

    



    

}