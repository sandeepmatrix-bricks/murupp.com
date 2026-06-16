<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use GuzzleHttp\Client;


use App\Models\BannerDetails;
use App\Models\NewArrival;
use App\Models\CollectionDetail;
use App\Models\ShopCategory;
use App\Models\ProductPolicy;
use App\Models\Testimonial;
use App\Models\SocialMedia;
use App\Models\Footer;
use App\Models\Wishlist;
use App\Models\About;
use App\Models\MasterCollections;

class HomeController extends Controller
{

    // === Home
    public function home(Request $request)
    {
        
        $collections = MasterCollections::select('collection_name', 'slug')
            ->whereNull('deleted_by')
            ->get();
        
        $banners = BannerDetails::whereNull('deleted_at')
            ->orderBy('created_at', 'asc')
            ->get()
            ->map(function ($banner) use ($collections) {
                $heading = strtolower(trim($banner->banner_heading));
                $title = strtolower(trim($banner->banner_title));
        
                $match = $collections->first(function ($collection) use ($heading, $title) {
                    $collection_name = strtolower(trim($collection->collection_name));
        
                    return stripos($heading, $collection_name) !== false ||
                           stripos($title, $collection_name) !== false ||
                           stripos($collection_name, $heading) !== false ||
                           stripos($collection_name, $title) !== false;
                });
        
                $banner->slug = $match ? $match->slug : null;
                return $banner;
            });
        
            // dd($banners);




        $newArrivals = NewArrival::whereNull('new_arrivals.deleted_at')
                                ->leftJoin('product_details', 'product_details.id', '=', 'new_arrivals.product_name') 
                                ->leftJoin('master_collections', 'master_collections.id', '=', 'product_details.collection_id') 
                                ->select(
                                    'new_arrivals.*', 
                                    'product_details.id as product_id', 
                                    'product_details.product_name', 
                                    'product_details.slug as product_slug',
                                    'master_collections.id as collection_id', 
                                    'master_collections.slug as collection_slug' 
                                )
                                ->orderBy('new_arrivals.created_at', 'asc')
                                ->get();

    
        $collectionDetail = CollectionDetail::whereNull('deleted_at')->orderBy('created_at', 'asc')->first(); 
        $productPolicies = ProductPolicy::whereNull('deleted_at')->orderBy('created_at', 'asc')->get(); 
        $testimonials = Testimonial::whereNull('deleted_at')->orderBy('created_at', 'asc')->get(); 
        $socialMedia = SocialMedia::whereNull('deleted_at')->orderBy('created_at', 'asc')->first(); 

        $shopCategories = DB::table('home_shop_category')
                        ->whereNull('home_shop_category.deleted_at')
                        ->leftJoin('master_product_category', 'master_product_category.id', '=', 'home_shop_category.image_title')
                        ->select(
                            'home_shop_category.*',
                            'master_product_category.slug',
                            'master_product_category.category_name'
                        )
                        ->orderBy('home_shop_category.created_at', 'asc')
                        ->get();

        $user = auth()->user();
        $wishlistItems = collect(); 
        
        if ($user) {
            $wishlistItems = Wishlist::where('user_id', $user->id)->pluck('product_id');
        }
                        

        return view('frontend.index', compact('banners','newArrivals','collectionDetail','shopCategories','productPolicies','testimonials','socialMedia','wishlistItems','user'));
    }

    // === About Us
    public function about_us(Request $request)
    { 
        $terms = About::whereNull('deleted_by')->get();
        return view('frontend.about_us', compact('terms'));
    }


    // === Thank you
    public function thankyou(Request $request)
    {
        
        return view('frontend.thankyou');
    }
    

    // === Contact Us
    public function contact(Request $request)
    {
        return view('frontend.contact');

    }

    // === For Contact Us form submission
    // public function contact_form(Request $request)
    // {
    //     // dd();
    //     // === First validate form fields
    //     $request->validate([
    //         'name'    => ['required', 'string', 'max:255', 'regex:/^[a-zA-Z\s]+$/'], 
    //         'email'   => 'required|email', 
    //         'message' => 'required|string',
    //         'g-recaptcha-response' => 'required',
    //     ], [
    //         'name.regex' => 'The name must not contain special characters or numbers.',
    //         'g-recaptcha-response.required' => 'Please verify that you are not a robot.',
    //     ]);
    
    //     // === Verify reCAPTCHA with Google
    //     $response = Http::asForm()->post('https://www.google.com/recaptcha/api/siteverify', [
    //         'secret'   => '6LcuRA4rAAAAAOffksX6PKCfIBkfBvwbtD-CHVpf', // Replace with your reCAPTCHA Secret Key
    //         'response' => $request->input('g-recaptcha-response'),
    //         'remoteip' => $request->ip(),
    //     ]);
    
    //     $body = $response->json();
    
    //     if (!$body['success']) {
    //         return back()
    //             ->withErrors(['g-recaptcha-response' => 'reCAPTCHA verification failed. Please try again.'])
    //             ->withInput();
    //     }
    
    //     // === If everything is valid, send the mail
    //     $emailData = [
    //         'name'    => $request->name,
    //         'email'   => $request->email,
    //         'message' => $request->message,
    //     ];
    
    //     Mail::send('frontend.contact-us-mail', ['emailData' => $emailData], function ($message) use ($emailData) {
    //         $subject = "Contact Details " . ($emailData['name'] ?? 'name');
    //         $message->to('riddhi@matrixbricks.com')
    //                 ->cc('shweta@matrixbricks.com')
    //                 ->subject($subject);
    //     });
    
    //     return redirect()->route('thank.you');
    // }
    
    
    public function contact_form(Request $request)
    {
        // === Validate form fields
        $request->validate([
            'name'    => ['required', 'string', 'max:255', 'regex:/^[a-zA-Z\s]+$/'], 
            'email'   => 'required|email', 
            'message' => 'required|string',
            'g-recaptcha-response' => 'required',
        ], [
            'name.regex' => 'The name must not contain special characters or numbers.',
            'g-recaptcha-response.required' => 'Please verify that you are not a robot.',
        ]);
    
        // === Verify reCAPTCHA with Google
        $response = Http::asForm()->post('https://www.google.com/recaptcha/api/siteverify', [
            'secret'   => '6LcuRA4rAAAAAOffksX6PKCfIBkfBvwbtD-CHVpf', // Replace with your reCAPTCHA Secret Key
            'response' => $request->input('g-recaptcha-response'),
            'remoteip' => $request->ip(),
        ]);
    
        $body = $response->json();
    
        if (!$body['success']) {
            return back()
                ->withErrors(['g-recaptcha-response' => 'reCAPTCHA verification failed. Please try again.'])
                ->withInput();
        }
    
        // === Prepare data for the email
        $emailData = [
            'name'    => $request->name,
            'email'   => $request->email,
            'message' => $request->message,
        ];
    
        // === Render the Blade view into HTML content
        $emailContent = View::make('frontend.contact-us-mail', $emailData)->render();
    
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
    
            // === Send the email via Microsoft Graph API
            $client->post('https://graph.microsoft.com/v1.0/users/murupp-noreply@Murupp.com/sendMail', [
                'headers' => [
                    'Authorization' => 'Bearer ' . $accessToken,
                    'Content-Type'  => 'application/json',
                ],
                'json' => [
                    'message' => [
                        'subject' => 'Murupp - Contact Submission',
                        'body' => [
                            'contentType' => 'HTML',
                            'content'     => $emailContent,
                        ],
                        'toRecipients' => [
                            ['emailAddress' => ['address' => 'contact@murupp.com']],
                        ],
                        // 'ccRecipients' => [
                        //     ['emailAddress' => ['address' => 'shweta@matrixbricks.com']],
                        //     ['emailAddress' => ['address' => 'riddhi@matrixbricks.com']],
                        //     ['emailAddress' => ['address' => 'onkar@matrixbricks.com']],
                        // ],
                    ],
                ],
            ]);
    
            return redirect()->route('thank.you');
    
        } catch (\Exception $e) {
            return back()->with('error', 'There was a problem sending your message. Please try again later.');
        }
    }

}