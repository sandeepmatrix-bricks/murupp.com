<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Http;
use GuzzleHttp\Client;
use Razorpay\Api\Api;
use Session;
use Exception;
use Carbon\Carbon;

use App\Models\User;
use App\Models\Payment;
use App\Models\OrderDetail;
use App\Models\OrderStatus;


class PaymentController extends Controller
{

    public function processPayment(Request $request) {
        // dd($request);

        $api = new Api(config('services.razorpay.key'), config('services.razorpay.secret'));

        $orderData = [
            'receipt'         => 'test_order_' . rand(),
            'amount'          => intval(str_replace(',', '', $request->amount)) * 100,
            'currency'        => 'INR',
            'payment_capture' => 1 
        ];
    
        try {
            $order = $api->order->create($orderData);
            // dd($order);
            return response()->json([
                'order_id'     => $order['id'],
                'razorpay_key' => config('services.razorpay.key'),
                'amount'       => $request->amount,
                'currency'     => 'INR',
                'mode'         => 'test'
            ]);
        } catch (Exception $e) {
            return response()->json(['error' => $e->getMessage()]);
        }
    }
    
 
    public function verifyPayment(Request $request) {
        // dd($request);
        try {
            $api = new Api(config('services.razorpay.key'), config('services.razorpay.secret'));
    
            \Log::info("Received Razorpay Payment Data", $request->all());

             // Check if essential data is present
            if (!$request->has(['razorpay_order_id', 'razorpay_payment_id', 'razorpay_signature'])) {
                \Log::error("Missing Razorpay payment parameters.");
                return response()->json([
                    'status' => 'Payment Verification Error',
                    'error'  => 'Missing Razorpay payment parameters.'
                ], 400);
            }



            $expectedSignature = hash_hmac(
                'sha256',
                $request->razorpay_order_id . "|" . $request->razorpay_payment_id,
                config('services.razorpay.secret')
            );

            // Log signature comparison
            \Log::info("Expected Signature: " . $expectedSignature);
            \Log::info("Received Signature: " . $request->razorpay_signature);

            // Verify signature
            if ($expectedSignature !== $request->razorpay_signature) {
                \Log::error("Signature Mismatch! Possible tampering.");
                return response()->json([
                    'status' => 'Payment Verification Failed',
                    'error'  => 'Invalid Signature'
                ], 403);
            }
            
    
            // If signature matches, proceed with order processing
            $status = 1; // Successful payment
            $orderData = $request->order_data;
        

            if (!empty($orderData) && isset($orderData['cart_items'])) {
                $productIds   = [];
                $productNames = [];
                $quantities   = [];
                $prices       = [];
                $images       = [];
                $sizes        = [];
                $prints        = [];
            
                foreach ($orderData['cart_items'] as $cartItem) {
                    $productIds[]   = (int) ($cartItem['product_id'] ?? 0);
                    $productNames[] = trim($cartItem['product_name']);
                    $quantities[]   = (int) ($cartItem['quantity'] ?? 1);
                    $prices[]       = (int) str_replace(',', '', $cartItem['price']); 
                    $images[]       = $cartItem['image'] ?? null;
                    $sizes[]        = $cartItem['size'] ?? "";
                    $prints[]        = $cartItem['print'] ?? "";
                }
            
                // Debugging Log to check data before inserting
                \Log::info("Order Data Before Insert", [
                    'product_ids' => json_encode($productIds),
                    'product_names' => json_encode($productNames),
                    'quantities' => json_encode($quantities),
                    'prices' => json_encode($prices),
                    'images'        => json_encode($images),
                    'sizes'         => json_encode($sizes),
                    'print'         => json_encode($prints),
                ]);
            
                try {

                    if (Auth::check()) {
                        $user = Auth::user();
                        $updateData = [];
                    
                        $customer = $orderData['customer_info'];
                    
                        if (empty($user->name) && !empty($customer['first_name'])) {
                            $updateData['name'] = $customer['first_name'];
                        }
                    
                        if (empty($user->last_name) && !empty($customer['last_name'])) {
                            $updateData['last_name'] = $customer['last_name'];
                        }
                    
                        if (empty($user->email) && !empty($customer['email'])) {
                            $updateData['email'] = $customer['email'];
                        }
                    
                        if (empty($user->phone) && !empty($customer['phone'])) {
                            $updateData['phone'] = $customer['phone'];
                        }
                    
                        if (!empty($updateData)) {
                            $user->update($updateData);
                            \Log::info("User details updated in users table", $updateData);
                        }
                    }


                    $order = OrderDetail::create([
                        'user_id'       => Auth::check() ? Auth::id() : null,
                        'order_id'       => $request->razorpay_order_id,
                        'payment_id'     => $request->razorpay_payment_id,
                        'customer_name'  => $orderData['customer_info']['first_name'] . ' ' . $orderData['customer_info']['last_name'],
                        'customer_email' => $orderData['customer_info']['email'],
                        'customer_phone' => $orderData['customer_info']['phone'],
                        'street' => $orderData['customer_info']['street'],
                        'city' => $orderData['customer_info']['city'],
                        'state' => $orderData['customer_info']['state'],
                        'postal_code' => $orderData['customer_info']['postal_code'],
                        'country' => $orderData['customer_info']['country'],
                        'billing_address' => $orderData['customer_info']['billing_address'],
                        'shipping_address' => $orderData['customer_info']['shipping_address'],
                        'description' => $orderData['customer_info']['description'],
                        'total_price'    => array_sum($prices),
                        'status'         => $status ?? 'pending', 
                        'product_ids'    => json_encode($productIds, JSON_UNESCAPED_UNICODE),
                        'product_names'  => json_encode($productNames, JSON_UNESCAPED_UNICODE),
                        'quantities'     => json_encode($quantities, JSON_UNESCAPED_UNICODE),
                        'prices'         => json_encode($prices, JSON_UNESCAPED_UNICODE),
                        'images'         => json_encode($images, JSON_UNESCAPED_UNICODE),
                        'sizes'          => json_encode($sizes, JSON_UNESCAPED_UNICODE),
                        'prints'          => json_encode($prints, JSON_UNESCAPED_UNICODE),
                        'created_at'     => Carbon::now(),
                        'created_by'     => Auth::check() ? Auth::id() : null,
                    ]);
            
                    Log::info("Order Inserted Successfully: ", ['order_id' => $order->id]);


                    OrderStatus::create([
                        'user_id'           => Auth::check() ? Auth::id() : null,
                        'order_id'          => $order->order_id,
                        'order_status' => ($status == 2) ? 'Pending' : 'Order Placed',
                        'status_updated_at' => Carbon::now(),
                        'status_updated_by' => Auth::check() ? Auth::id() : null,
                    ]);


                    // Reduce available_quantity in product_details table
                    foreach ($productIds as $index => $productId) {
                        DB::table('product_details')
                            ->where('id', $productId)
                            ->decrement('available_quantity', $quantities[$index]);
                    }

                    if (Auth::check()) {
                        DB::table('carts')
                            ->where('user_id', Auth::id())
                            ->whereIn('product_id', $productIds) 
                            ->delete();
                
                        \Log::info("Cart items deleted for user: " . Auth::id());
                    }


                    // Invoce Generation and sending mail 
                    
                    $invoiceNumber = mt_rand(10000000, 99999999); 
                    $invoiceFileName = 'invoice_' . $invoiceNumber . '.pdf';
                    $pdfDirectory = public_path('/murupp/invoices');
                    
                    // Ensure directory exists
                    if (!File::exists($pdfDirectory)) {
                        File::makeDirectory($pdfDirectory, 0777, true, true);
                    }
                    
                    $pdfPath = $pdfDirectory . '/' . $invoiceFileName;
                    \Log::info("Order Data Before PDF Generation", ['order' => $order]);
                    
                                 
                    // Save invoice number in the database
                    $order->update(['invoice_id' => $invoiceNumber]);

                    // Generate and save PDF
                    $pdf = Pdf::loadView('frontend.invoice_pdf', ['order' => json_decode(json_encode($order), true)]);

                    $pdf->save($pdfPath);
       
                    
                    Log::info("Invoice PDF Generated: " . $invoiceFileName);
                    
                    
                    // === Prepare Email Content
                    $emailData = [
                        'name'           => $order->customer_name,
                        'email'          => $order->customer_email,
                        'invoice_number' => $invoiceNumber,
                    ];
                    
                    $salesEmailContent   = View::make('frontend.order_sales_mail', ['order' => $order])->render();
                    $customerEmailContent = View::make('frontend.invoice_mail', ['order' => $order])->render();
                    
                    // === Read PDF Content and encode in base64
                    $base64Invoice = base64_encode(file_get_contents($pdfPath));
                    
                    try {
                        // === Get Microsoft Graph Access Token
                        $client = new Client();
                        $tokenResponse = $client->post("https://login.microsoftonline.com/a261a09a-c823-4494-a839-27407cc41885/oauth2/v2.0/token", [
                            'form_params' => [
                                'client_id'     => '9989f9fd-8118-4dd0-9baa-0593807b73c5',
                                'client_secret' => 'byZ8Q~voXLKhPV0Gi3OcMQVkt2FGTMX2Fcwp5a1K',
                                'scope'         => 'https://graph.microsoft.com/.default',
                                'grant_type'    => 'client_credentials',
                            ]
                        ]);
                    
                        $accessToken = json_decode($tokenResponse->getBody()->getContents())->access_token;
                    
                        // === 1. Email to Sales (no attachment)
                        $client->post('https://graph.microsoft.com/v1.0/users/murupp-noreply@Murupp.com/sendMail', [
                            'headers' => [
                                'Authorization' => 'Bearer ' . $accessToken,
                                'Content-Type'  => 'application/json',
                            ],
                            'json' => [
                                'message' => [
                                    'subject' => 'New Order Placed - # ' . ($order->invoice_id ?? $order->order_id),
                                    'body' => [
                                        'contentType' => 'HTML',
                                        'content'     => $salesEmailContent,
                                    ],
                                    'toRecipients' => [
                                        ['emailAddress' => ['address' => 'sales@murupp.com']],
                                    ],
                                    // 'ccRecipients' => [
                                    //     ['emailAddress' => ['address' => 'shweta@matrixbricks.com']],
                                    //     ['emailAddress' => ['address' => 'riddhi@matrixbricks.com']],
                                    //     ['emailAddress' => ['address' => 'onkar@matrixbricks.com']],
                                    // ],
                                ],
                            ],
                        ]);
                    
                        // === 2. Email to Customer with PDF Invoice
                        $client->post('https://graph.microsoft.com/v1.0/users/murupp-noreply@Murupp.com/sendMail', [
                            'headers' => [
                                'Authorization' => 'Bearer ' . $accessToken,
                                'Content-Type'  => 'application/json',
                            ],
                            'json' => [
                                'message' => [
                                    'subject' => 'Your Invoice - ' . $order->invoice_id,
                                    'body' => [
                                        'contentType' => 'HTML',
                                        'content'     => $customerEmailContent,
                                    ],
                                    'toRecipients' => [
                                        ['emailAddress' => ['address' => $order->customer_email]],
                                    ],
                                    // 'ccRecipients' => [
                                    //     ['emailAddress' => ['address' => 'shweta@matrixbricks.com']],
                                    //     ['emailAddress' => ['address' => 'riddhi@matrixbricks.com']],
                                    //     ['emailAddress' => ['address' => 'onkar@matrixbricks.com']],
                                    // ],
                                    'attachments' => [
                                        [
                                            '@odata.type'   => '#microsoft.graph.fileAttachment',
                                            'name'          => $invoiceFileName,
                                            'contentBytes'  => $base64Invoice,
                                            'contentType'   => 'application/pdf',
                                        ],
                                    ],
                                ],
                            ],
                        ]);
                    
                    } catch (\Exception $e) {
                        Log::error("Microsoft Graph Email Error: " . $e->getMessage());
                    }
                     

                } catch (\Exception $e) {
                    \Log::error("Order Insert Error: " . $e->getMessage());
                    dd("Error: " . $e->getMessage());
                }
            }
            
            return response()->json(['status' => $status]);
    
        } catch (\Exception $e) {
            Log::error("Razorpay Verification Error: " . $e->getMessage());
    
            return response()->json([
                'status' => 'Payment Verification Error',
                'error'  => $e->getMessage()

            ], 500);
        }
    }
    
    
    
    // public function sendInvoiceEmail($orderId)
    // {
    //     //  dd($orderId);
    //     try {
    //         // Fetch order details
    //         $order = OrderDetail::findOrFail($orderId);
    //     //   dd($order);
    
    //         // Generate invoice number if missing
    //         if (empty($order->invoice_id)) {
    //             $invoiceNumber = mt_rand(10000000, 99999999);
    //             $order->update(['invoice_id' => $invoiceNumber]);
    //         } else {
    //             $invoiceNumber = $order->invoice_id;
    //         }
    
    //         // Define file name & directory
    //         $invoiceFileName = 'invoice_' . $invoiceNumber . '.pdf';
    //         $pdfDirectory    = public_path('/murupp/invoices');
    
    //         if (!File::exists($pdfDirectory)) {
    //             File::makeDirectory($pdfDirectory, 0777, true, true);
    //         }
    
    //         $pdfPath = $pdfDirectory . '/' . $invoiceFileName;
    
    //         // Generate and save PDF
    //         $pdf = Pdf::loadView('frontend.invoice_pdf', ['order' => json_decode(json_encode($order), true)]);
    //         $pdf->save($pdfPath);
    
    //         Log::info("Invoice PDF Generated for Order ID {$orderId}: " . $invoiceFileName);
    
    //         // === Prepare Email Content
    //         $salesEmailContent    = View::make('frontend.order_sales_mail', ['order' => $order])->render();
    //         $customerEmailContent = View::make('frontend.invoice_mail', ['order' => $order])->render();
    //         $base64Invoice        = base64_encode(file_get_contents($pdfPath));
    
    //         // === Get Microsoft Graph Access Token
    //         $client = new \GuzzleHttp\Client();
    //         $tokenResponse = $client->post("https://login.microsoftonline.com/a261a09a-c823-4494-a839-27407cc41885/oauth2/v2.0/token", [
    //             'form_params' => [
    //                 'client_id'     => '9989f9fd-8118-4dd0-9baa-0593807b73c5',
    //                 'client_secret' => 'byZ8Q~voXLKhPV0Gi3OcMQVkt2FGTMX2Fcwp5a1K',
    //                 'scope'         => 'https://graph.microsoft.com/.default',
    //                 'grant_type'    => 'client_credentials',
    //             ]
    //         ]);
    
    //         $accessToken = json_decode($tokenResponse->getBody()->getContents())->access_token;
    
    //         // === 1. Send to Sales (without attachment)
    //         $client->post('https://graph.microsoft.com/v1.0/users/murupp-noreply@Murupp.com/sendMail', [
    //             'headers' => [
    //                 'Authorization' => 'Bearer ' . $accessToken,
    //                 'Content-Type'  => 'application/json',
    //             ],
    //             'json' => [
    //                 'message' => [
    //                     'subject' => 'New Order Placed - # ' . ($order->invoice_id ?? $order->order_id),
    //                     'body' => [
    //                         'contentType' => 'HTML',
    //                         'content'     => $salesEmailContent,
    //                     ],
    //                     'toRecipients' => [
    //                         ['emailAddress' => ['address' => 'sales@murupp.com']],
    //                     ],
    //                 ],
    //             ],
    //         ]);
    
    //         // === 2. Send to Customer (with PDF Invoice)
    //         $client->post('https://graph.microsoft.com/v1.0/users/murupp-noreply@Murupp.com/sendMail', [
    //             'headers' => [
    //                 'Authorization' => 'Bearer ' . $accessToken,
    //                 'Content-Type'  => 'application/json',
    //             ],
    //             'json' => [
    //                 'message' => [
    //                     'subject' => 'Your Invoice - ' . $order->invoice_id,
    //                     'body' => [
    //                         'contentType' => 'HTML',
    //                         'content'     => $customerEmailContent,
    //                     ],
    //                     'toRecipients' => [
    //                         ['emailAddress' => ['address' => $order->customer_email]],
    //                         // ['emailAddress' => ['address' => 'riddhi@matrxibricks.com']],
                            
    //                     ],
    //                     'attachments' => [
    //                         [
    //                             '@odata.type'   => '#microsoft.graph.fileAttachment',
    //                             'name'          => $invoiceFileName,
    //                             'contentBytes'  => $base64Invoice,
    //                             'contentType'   => 'application/pdf',
    //                         ],
    //                     ],
    //                 ],
    //             ],
    //         ]);
    
    //         Log::info("Invoice email sent successfully for Order ID: {$orderId}");
    
    //         return response()->json(['success' => true, 'message' => 'Invoice email sent successfully.']);
    
    //     } catch (\Exception $e) {
    //         Log::error("Invoice Email Error for Order {$orderId}: " . $e->getMessage());
    //         return response()->json(['success' => false, 'error' => $e->getMessage()]);
    //     }
    // }


}