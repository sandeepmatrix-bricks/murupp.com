<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\View;
use GuzzleHttp\Client;

use App\Models\ProductDetails;
use App\Models\ProductCategory;
use App\Models\DressesDetails;
use App\Models\ProductSizes;
use App\Models\ProductFabrics;
use App\Models\FabricsComposition;
use App\Models\Wishlist;


class ProductController extends Controller
{
    public function show($slug)
    {
        $product = ProductDetails::where('slug', $slug)->whereNull('deleted_at')->firstOrFail();
        $category = ProductCategory::find($product->category_id);
        $imageTitle = optional($category)->image_title ?? '';
    
        // Fetch gallery images
        $galleryImages = json_decode($product->gallery_images, true) ?? [];
    
        // Fetch all size data and structure it for the table
        $sizeCharts = ProductSizes::whereNull('deleted_at')->get()->groupBy('size');
    
        // Fetch fabric name from master_product_fabrics
        $fabric = ProductFabrics::where('id', $product->product_fabric_id)->value('fabrics_name');
    
        // Fetch fabric composition from master_fabrics_composition
        $fabricComposition = FabricsComposition::where('id', $product->fabric_composition_id)->value('composition_name');
    
        // Fetch related products (same category but exclude current product)
        $relatedProducts = ProductDetails::where('category_id', $product->category_id)
            ->where('id', '!=', $product->id) 
            ->whereNull('deleted_at')
            ->take(5) 
            ->get();
    
        // Decode JSON to get the selected size IDs
        $productSizeIds = json_decode($product->sizes, true) ?? [];

        // Fetch matching sizes from ProductSizes table
        $productSizes = ProductSizes::whereIn('id', $productSizeIds)
            ->whereNull('deleted_at')
            ->pluck('size', 'id'); 

        $productColor = json_decode($product->colors, true) ?? [];


        $productprints = json_decode($product->product_prints, true) ?? []; // Image filenames
        $productPrintIds = json_decode($product->print_name, true) ?? []; // Print IDs
        
        // Fetch print names based on IDs
        $productprintsname = [];
        if (!empty($productPrintIds)) {
            $productprintsname = DB::table('master_product_print')
                ->whereIn('id', $productPrintIds)
                ->pluck('print_name', 'id')
                ->toArray();
        }
        
        // Combine prints with names
        $printData = [];
        foreach ($productPrintIds as $index => $id) {
            if (isset($productprintsname[$id]) && isset($productprints[$index])) {
                $printData[] = [
                    'name' => $productprintsname[$id], 
                    'image' => $productprints[$index], 
                ];
            }
        }
 
        return view('frontend.product-detail', compact(
            'product', 'category', 'galleryImages', 'sizeCharts', 'fabric', 'fabricComposition', 'relatedProducts', 'productSizes','productColor','productprints','productprintsname','printData'
        ));
    }
    
    
    public function send_contact(Request $request)
    {
        $request->validate([
            'name'    => ['required', 'string', 'max:255', 'regex:/^[a-zA-Z\s]+$/'], 
            'email'   => 'required|email', 
            'phone'   => 'required|digits:10', 
            'subject' => 'required|string|max:255',
            'message' => 'required|string',
            'g-recaptcha-response' => 'required',
        ], [
            'name.regex' => 'The name must not contain special characters or numbers.',
            'phone.digits' => 'The contact number must be exactly 10 digits.',
            'g-recaptcha-response.required' => 'Please verify that you are not a robot.',
        ]);
    
        // === Verify reCAPTCHA with Google
        $response = Http::asForm()->post('https://www.google.com/recaptcha/api/siteverify', [
            'secret'   => '6LcuRA4rAAAAAOffksX6PKCfIBkfBvwbtD-CHVpf',
            'response' => $request->input('g-recaptcha-response'),
            'remoteip' => $request->ip(),
        ]);
    
        $body = $response->json();
    
        if (!$body['success']) {
            return back()
                ->withErrors(['g-recaptcha-response' => 'reCAPTCHA verification failed. Please try again.'])
                ->withInput();
        }
    
        // === Prepare email data
        $emailData = [
            'name'         => $request->name,
            'email'        => $request->email,
            'phone'        => $request->phone,
            'subject'      => $request->subject,
            'message'      => $request->message,
            'product_name' => $request->product_name ?? 'N/A',
        ];
    
        // === Render Blade views
        $adminEmailContent = View::make('frontend.contact-mail', compact('emailData'))->render();
        $userEmailContent  = View::make('frontend.contact-confirmation', compact('emailData'))->render();
    
        try {
            // === Get access token from Microsoft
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
    
            // === Send to admin (riddhi@matrixbricks.com)
            $client->post('https://graph.microsoft.com/v1.0/users/murupp-noreply@Murupp.com/sendMail', [
                'headers' => [
                    'Authorization' => 'Bearer ' . $accessToken,
                    'Content-Type'  => 'application/json',
                ],
                'json' => [
                    'message' => [
                        'subject' => "Customized Size Request for " . ($emailData['product_name'] ?? 'Product'),
                        'body' => [
                            'contentType' => 'HTML',
                            'content'     => $adminEmailContent,
                        ],
                        'toRecipients' => [
                            ['emailAddress' => ['address' => 'enquiry@murupp.com']],
                        ],
                        // 'ccRecipients' => [
                        //     ['emailAddress' => ['address' => 'shweta@matrixbricks.com']],
                        //     ['emailAddress' => ['address' => 'riddhi@matrixbricks.com']],
                        //     ['emailAddress' => ['address' => 'onkar@matrixbricks.com']],
                        // ],
                    ],
                ],
            ]);
    
    
            // === Send confirmation to user with CC
            $client->post('https://graph.microsoft.com/v1.0/users/murupp-noreply@Murupp.com/sendMail', [
                'headers' => [
                    'Authorization' => 'Bearer ' . $accessToken,
                    'Content-Type'  => 'application/json',
                ],
                'json' => [
                    'message' => [
                        'subject' => 'Contact Confirmation',
                        'body' => [
                            'contentType' => 'HTML',
                            'content'     => $userEmailContent,
                        ],
                        'toRecipients' => [
                            ['emailAddress' => ['address' => $emailData['email']]],
                        ],
                        // 'ccRecipients' => [
                        //     ['emailAddress' => ['address' => 'shweta@matrixbricks.com']],
                        // ],
                    ],
                ],
            ]);
    
    
            return back()->with('message', 'Enquiry submitted successfully!');
        } catch (\Exception $e) {
            return back()->with('error', 'There was a problem sending your message. Please try again later.');
        }
    }
        
    
    
    
    
    // Wishlist Pages
    public function wish_list(Request $request)
    {
        $userId = auth()->id(); // Get logged-in user's ID

        // Fetch wishlist items for the user
        $wishlistItems = DB::table('wishlists')
            ->where('user_id', $userId)
            ->get();

        // Fetch product details for the wishlist items
        $productIds = $wishlistItems->pluck('product_id')->toArray();

        $products = DB::table('product_details')
            ->whereIn('id', $productIds)
            ->get();
        // dd($products);
        return view('frontend.wishlist', compact('products'));
    }

    

}
