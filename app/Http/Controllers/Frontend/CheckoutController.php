<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Hash;
use Carbon\Carbon;
use Illuminate\Support\Facades\Session;

use App\Http\Controllers\Frontend\CartController;
use App\Models\ProductDetails;
use App\Models\OrderDetail;
use App\Models\Carts;
use App\Models\Otp;
use App\Models\User;


class CheckoutController extends Controller
{

    public function checkout(Request $request)
    {
        $userId = Auth::id();
        $sessionId = Session::getId();
    
        // Fetch cart items
        $cartItems = DB::table('carts')
        ->join('product_details', 'carts.product_id', '=', 'product_details.id')
        ->where(function ($query) use ($userId, $sessionId) {
            if ($userId) {
                $query->where('carts.user_id', $userId);
            } else {
                $query->where('carts.session_id', $sessionId);
            }
        })
        ->select('carts.*', 'product_details.product_name', 'product_details.slug') 
        ->whereNull('carts.deleted_at')
        ->get();

        // Calculate total price
        $total = $cartItems->sum('product_total_price');
    
        return view('frontend.checkout', compact('cartItems', 'total'));
    }


    public function order_confirmation(Request $request)
    {
        $orderId = $request->query('order_id'); 
    
        $order = OrderDetail::where('order_id', $orderId)->first(); 
        // dd($order);
    
        if (!$order) {
            return redirect()->route('frontend.index')->with('error', 'Order not found.');
        }
    
        return view('frontend.order-confirmation', compact('order'));
    }
    


    public function sendOtp(Request $request)
    {
        $mobile = $request->mobile;

        if (!preg_match('/^[6-9]\d{9}$/', $mobile)) {
            return response()->json(['success' => false, 'message' => 'Invalid mobile number']);
        }
        
        $userExists = User::where('phone', $mobile)->exists();
        if ($userExists) {
            return response()->json(['success' => false, 'message' => 'This mobile number is already registered. Please log in.']);
        }

        $otp = rand(100000, 999999);

        Otp::updateOrCreate(
            ['mobile_no' => $mobile],
            ['otp' => $otp, 'created_at' => Carbon::now()]
        );

        // API Credentials

        $accountId = config('services.smscountry.api_key');
        $apiToken = config('services.smscountry.api_token');
        $senderID = config('services.smscountry.sender_id');
        $apiUrl = "https://restapi.smscountry.com/v0.1/Accounts/$accountId/SMSes";

        // Send OTP via API
        $response = Http::withBasicAuth($accountId, $apiToken)
            ->withHeaders(['Content-Type' => 'application/json'])
            ->post($apiUrl, [
                "Text" => "Dear Customer, $otp is your login verification code. - Murupp",
                "Number" => $mobile,
                "SenderId" => $senderID,
                "Tool" => "API"
            ]);

        $responseData = $response->json();
        
        // dd($responseData);

        if (isset($responseData['Success']) && strtolower($responseData['Success']) === "true") {
            return response()->json(['success' => true, 'message' => 'OTP sent successfully!']);
        } else {
            return response()->json([
                'success' => false,
                'message' => 'Failed to send OTP.',
                'error' => $responseData
            ]);
        }
    }


    // public function verifyOtp(Request $request)
    // {
    //     $mobile = $request->mobile;
    //     $enteredOtp = $request->otp;
    //     $password = $request->password;
        
    //     // dd($password);
    
    //     $otpRecord = Otp::where('mobile_no', $mobile)->first();
    
    //     if (!$otpRecord) {
    //         return response()->json(['success' => false, 'message' => 'Invalid OTP.']);
    //     }
    
    //     // Check if OTP is expired (older than 5 minutes)
    //     if (Carbon::parse($otpRecord->created_at)->addMinutes(5)->isPast()) {
    //         return response()->json(['success' => false, 'message' => 'OTP expired. Please request a new one.']);
    //     }
    
    //     // If OTP matches
    //     if ($otpRecord->otp == $enteredOtp) {
    
    //         // Check if user already exists
    //         $user = User::where('phone', $mobile)->first();
            
    //         if (!$user) {
    //             // Create new user with hashed password
    //             $user = User::create([
    //                 'phone' => $mobile,
    //                 'password' => Hash::make($password), 
    //             ]);
    //         }
       
    //         // Log in the user
    //         Auth::login($user);

    //         // Delete OTP record after successful verification
    //         $otpRecord->delete(); 
    
    //         return response()->json([
    //             'success' => true,
    //             'message' => 'OTP Verified Successfully!',
    //             'redirect' => url()->current() // Redirect to the same page
    //         ]);
    //     } else {
    //         return response()->json(['success' => false, 'message' => 'Invalid OTP.']);
    //     }
    // }
    
    
    public function verifyOtp(Request $request)
    {
        
        // ✅ Validation for mobile & OTP
        $request->validate([
            'mobile'   => 'required|digits:10|numeric', // exactly 10 digits, numeric only
            'otp'      => 'required|digits:6|numeric',  // assuming OTP is 6 digits
            'password' => 'nullable|min:6',             // optional but must be at least 6 chars
        ]);
    
        
        $password = $request->password;
        
        Log::info('🔍 OTP Verification started for mobile: ' . $request->mobile);
    
        $otpRecord = OTP::where('mobile_no', $request->mobile)
            ->orderBy('inserted_at', 'desc')
            ->first();
    
        if (!$otpRecord) {
            return response()->json(['success' => false, 'message' => 'OTP not found']);
        }
    
        if ($otpRecord->otp != $request->otp) {
            return response()->json(['success' => false, 'message' => 'Invalid OTP']);
        }
    
        // ✅ OTP matched
        Log::info('✅ OTP matched for mobile: ' . $request->mobile);
    
        // 🔍 Find or create user
        $user = User::where('phone', $request->mobile)->first();
    
        if (!$user) {
            $user = User::create([
                'phone'   => $request->mobile,
                'password' => Hash::make($password),
            ]);
            Log::info('🆕 New user created with ID: ' . $user->id . ' for mobile: ' . $request->mobile);
        }
    
        // ✅ Store session IDs
        $userId        = $user->id;
        $currentSession = Session::getId();
        $guestSession   = session('guest_user_details.session_id');
    
        Log::info("📌 Current session: {$currentSession}, Guest session: {$guestSession}");
    
        // 🔍 Log cart count BEFORE login
        Log::info("🛒 Checking carts BEFORE login for session: {$currentSession}");
        Log::info("Count: " . Carts::where('session_id', $currentSession)->count());
    
        // ✅ Check both guest and current sessions for carts
        $sessionsToCheck = array_filter([$guestSession, $currentSession]);
    
        foreach ($sessionsToCheck as $sessionId) {
            $cartItems = Carts::where('session_id', $sessionId)->get();
            Log::info("📦 Cart items found for session {$sessionId}: " . $cartItems->count());
    
            if ($cartItems->count() > 0) {
                DB::transaction(function () use ($cartItems, $userId, $sessionId) {
                    foreach ($cartItems as $cart) {
                        Log::info("➡️ Updating cart ID: {$cart->id}, old user_id: {$cart->user_id}, session: {$sessionId}, new user_id: {$userId}");
                        $cart->update([
                            'user_id'    => $userId,
                            'session_id' => null,
                        ]);
                    }
                });
            }
        }
    
        // ✅ Login the user
        Auth::login($user);
        Log::info('🔑 User logged in with ID: ' . $userId);
    
        // ✅ After login check
        Log::info("🛒 Checking carts AFTER login for user: {$userId}");
        Log::info("Count: " . Carts::where('user_id', $userId)->count());
    
        // 🗑️ Delete OTP after successful verification
        $otpRecord->delete();
        Log::info('🗑️ OTP record deleted for mobile: ' . $request->mobile);
    
        return response()->json(['success' => true, 'message' => 'OTP verified successfully']);
    }



    public function getLocation($pincode)
    {
        $data = DB::table('pincode_table')->where('Pincode', $pincode)->first();
    
        if ($data) {
            return response()->json([
                'city' => $data->City,
                'state' => $data->State,
            ]);
        }
    
        return response()->json([
            'message' => 'Pincode not found'
        ], 404);
    }
        


}