<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>New Order Placed</title>
    
        <style>
            .header {
                font-size: 24px;
                font-weight: bold;
                color: #444;
                margin-bottom: 20px;
                text-align: center; /* Centers inline elements like img */
            }
    
            .logo {
                width: 50%;
                max-width: 200px;
                height: auto;
                display: block;
                margin: 0 auto; /* Centers the image */
            }
            
            .footer {
                font-size: 14px;
                color: #000;
                margin-top: 20px;
                border-top: 1px solid #ddd;
                padding-top: 10px;
            }
        </style>
</head>
    <body style="font-family: Arial, sans-serif; color: #333; line-height: 1.6;">
    
    <div class="header">
        <img src="{{ asset('public/frontend/assets/images/logo/logo.webp') }}" alt="Murupp" class="logo">
    </div><br>
    
    <h2>New Order Placed - # {{ $order->invoice_id ?? $order->order_id }}</h2>

    <p><strong>Customer Name:</strong> {{ $order->customer_name }}</p>
    <p><strong>Email:</strong> {{ $order->customer_email }}</p>
    <p><strong>Phone:</strong> {{ $order->customer_phone }}</p>
    <p><strong>Billing Address:</strong> {{ $order->billing_address }}</p>
    <p><strong>Shipping Address:</strong> {{ $order->shipping_address }}</p>
    <p><strong>Description:</strong> {{ $order->description }}</p>
    
    <p><strong>Total Price:</strong> ₹{{ number_format($order->total_price, 2) }}</p>
    <p><strong>Status:</strong> {{ $order->status == 1 ? 'Paid Online' : ucfirst($order->status) }}</p>

    
    <hr>

    <h3>Product Details</h3>
    @php
        $productNames = json_decode($order->product_names, true);
        $quantities   = json_decode($order->quantities, true);
        $prices       = json_decode($order->prices, true);
    @endphp

    <table border="1" cellpadding="5" cellspacing="0" style="border-collapse: collapse; width: 100%;">
        <thead style="background-color: #f2f2f2;">
            <tr>
                <th>#</th>
                <th>Product</th>
                <th>Qty</th>
                <th>Price</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($productNames as $index => $productName)
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td>{{ $productName }}</td>
                    <td>{{ $quantities[$index] }}</td>
                    <td>₹{{ number_format($prices[$index], 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table><br>
    
    

    <div class="footer">
        <p><strong>Team Murupp</strong></p>
    </div>


</body>
</html>
