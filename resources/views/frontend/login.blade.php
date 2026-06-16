<!doctype html>
<html lang="en">
    
<head>
    @include('components.frontend.head')
</head>
	   

<body class="preload-wrapper">

        @include('components.frontend.header')


         <!-- page-title -->
         <div class="page-title" style="background-image: url(images/bg/page-title.webp);">
            <div class="container">
                <div class="row">
                    <div class="col-12">
                        <h3 class="heading text-center">Login</h3>
                        <ul class="breadcrumbs d-flex align-items-center">
                            <li>
                                <a class="link" href="{{ route('frontend.index') }}">Home</a>
                            </li>
                            <li>
                                <i class="icon-arrRight"></i>
                            </li>
                            <li>
                                Login
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
        <!-- /page-title -->


        <!-- login -->
        <section class="flat-spacing">
            <div class="container">
                <div class="login-wrap">
                    <div class="left">
                        <div class="heading">
                            <h4>Login</h4>
                        </div>
                        <form action="{{ route('login.store') }}" method="POST" id="loginForm" class="form-login form-has-password">
                            @csrf
                            <div class="wrap">
                                <fieldset class="">
                                    <input class="" type="text" placeholder="Mobile or email address*" name="email" tabindex="2" value="" aria-required="true">
                                    <div class="text-danger mt-1" id="emailError"></div>
                                </fieldset>
                                
                                <fieldset class="position-relative password-item">
                                    <input class="input-password" type="password" placeholder="Password*" name="password" tabindex="2" value="" aria-required="true">
                                    <span class="toggle-password unshow">
                                        <i class="icon-eye-hide-line"></i>
                                    </span>
                                    <div class="text-danger mt-1" id="passwordError"></div>
                                </fieldset>
                                
                                <div class="d-flex align-items-center justify-content-between">
                                    <div class="tf-cart-checkbox">
                                        <div class="tf-checkbox-wrapp">
                                            <input class="" type="checkbox" id="login-form_agree" name="remember_me">
                                            <div>
                                                <i class="icon-check"></i>
                                            </div>
                                        </div>
                                        <label for="login-form_agree">
                                            Remember me
                                        </label>
                                    </div>
                                    <a href="{{ route('user.forgotpassword') }}" class="font-2 text-button forget-password link">Forgot Your Password?</a>
                                </div>
                            </div>
                            <div class="button-submit">
                                <button class="tf-btn btn-fill" type="submit">
                                    <span class="text text-button">Login</span>
                                </button>
                            </div>
                        </form>
                    </div>
                    <div class="right">
                        <h4 class="mb_8">New Customer</h4>
                        <p class="text-secondary">Be part of our growing family of new customers! Join us today and unlock a world of exclusive benefits, offers, and personalized experiences.</p>
                        <a href="{{ route('user.registration') }}" class="tf-btn btn-fill"><span class="text text-button">Register</span></a>
                    </div>
                </div>
            </div>
        </section>
        <!-- /login -->



        @include('components.frontend.footer')

        @include('components.frontend.main-js')


        <script>
            document.addEventListener('DOMContentLoaded', function() {
            const form = document.getElementById('loginForm');
        
            form.addEventListener('submit', function(e) {
                let isValid = true;
        
                let loginInput = document.querySelector('input[name="email"]').value.trim();
                let password = document.querySelector('input[name="password"]').value.trim();
        
                let emailError = document.getElementById("emailError");
                let passwordError = document.getElementById("passwordError");
        
                // Reset errors
                emailError.innerText = "";
                passwordError.innerText = "";
        
                console.log("Login Input:", loginInput);
                console.log("Password Input:", password);
        
                let emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                let phoneRegex = /^[6-9]\d{9}$/;
        
                if (loginInput === "") {
                    emailError.innerText = "The email or mobile field is required.";
                    console.log("Validation Error: email/mobile empty");
                    isValid = false;
                } else if (!emailRegex.test(loginInput) && !phoneRegex.test(loginInput)) {
                    emailError.innerText = "Please enter a valid email or 10-digit mobile number.";
                    console.log("Validation Error: email/mobile invalid format");
                    isValid = false;
                }
        
                if (password === "") {
                    passwordError.innerText = "The password field is required.";
                    console.log("Validation Error: password empty");
                    isValid = false;
                }
        
                if (!isValid) {
                    console.log("Form submission prevented due to validation errors.");
                    e.preventDefault(); // prevent submission
                } else {
                    console.log("Form validated successfully, submitting...");
                }
            });
        });
        </script>


</body>

</html>