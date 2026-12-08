<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"/>
    <meta http-equiv="X-UA-Compatible" content="IE=edge"/>
    <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
    <title>{{ config('app.name') }}</title>
    <!-- bootstrap css link  -->
    <link rel="stylesheet" href="{{ asset('css/bootstrap.min.css') }}"/>
    <!-- own css file  -->
    <link rel="stylesheet" href="{{ asset('redesign/css/style.css') }}"/>
    @include('backend.includes.partial.favicon')
</head>
<body class="login_body">

<main class="login">

    <div class="container-fluid">
        <div class="row login-row">
            <div class="inner-div col-lg-4">
                <div class="logo">
                    <img width="150" src="{{ asset('backend/images/logo/logo_dark.png') }}" alt="logo-img"/>
                </div>
                <div class="fir-inner">
                    <h4 class="login d-flex align-items-center justify-content-center">
                        {{ __('User Login') }}
                    </h4>
                    <p class="text-center">
                        {{ __('Sign in to access your tours') }}
                    </p>
                    
                    @if(session('success'))
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            {{ session('success') }}
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    @endif

                    @if(session('status'))
                        <div class="alert alert-info alert-dismissible fade show" role="alert">
                            {{ session('status') }}
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    @endif
                    
                    <form class="d-flex flex-column align-items-center" method="POST" action="{{ route('login') }}">
                        @csrf
                        @if(request('redirect'))
                            <input type="hidden" name="redirect" value="{{ request('redirect') }}">
                        @endif
                        <div class="form-group login-custum-form-group">
                            <label for="email">{{ __('Email') }}</label>
                            <input type="email" id="email" placeholder="Email"
                                   class="form-control @error('email') is-invalid @enderror" name="email"
                                   value="{{ old('email') }}" required autocomplete="email" autofocus
                            />
                            <x-error field="email"/>
                        </div>
                        <div class="form-group login-custum-form-group">
                            <label for="password">{{ __('Password') }}</label>
                            <input
                                placeholder="Password"
                                class="form-control @error('password') is-invalid @enderror"
                                name="password" id="password" type="password"
                                required autocomplete="current-password"
                            >
                        </div>
                        <div class="text-end w-100 mb-2">
                            <a href="{{ route('password.request') }}" class="text-decoration-none fw-bold" style="color: #099F9A;">
                                {{ __('Forgot Password?') }}
                            </a>
                        </div>
                        <div class="check-main w-100">
                            <div class="checkbox">
                                <input class=" m-0 p-0" type="checkbox" id="checkbox" />
                                <label for="checkbox" class="m-0 p-0">Remember me</label>
                            </div>
                        </div>
                        <button type="submit" class="btn-login btn form-control">Login</button>
                        
                        <div class="text-center mt-3">
                            <p class="m-0">
                                {{ __("Don't have an account?") }} 
                                <a href="{{ route('register') }}" class="text-decoration-none fw-bold" style="color: #099F9A;">
                                    {{ __('Sign up here') }}
                                </a>
                            </p>
                        </div>
                    </form>
                </div>
            </div>
            <div class="col-lg-8 sec-col">
{{--                <div class="ell-img">--}}
{{--                    <img src="{{ asset('redesign/images/Group 4738.png') }}" alt="sec-bg"/>--}}
{{--                </div>--}}
{{--                <div class="sec-inner">--}}
{{--                    <div class="ellipse">--}}
{{--                        <img src="{{ asset('redesign/images/logo.png') }}" alt="ellipse-logo"/>--}}
{{--                    </div>--}}
{{--                    <h1 class="text-white">{{ __('Welcome To Tetra') }}</h1>--}}
{{--                    <p class="text-white">--}}
{{--                        {{ __('Tetra3D is a 3D renderer written in Go. It is largely--}}
{{--                        implemented in software, but uses Ebiten to render the triangles--}}
{{--                        and perform depth testing through hardware.') }}--}}
{{--                    </p>--}}
{{--                </div>--}}
                <img src="{{asset('redesign/images/login-hero-banner.gif')}}" alt="login-page-img">
            </div>
        </div>
    </div>
</main>

<!-- bootstrap script links -->
<script
    src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.10.2/dist/umd/popper.min.js"
    integrity="sha384-7+zCNj/IqJ95wo16oMtfsKbZ9ccEh31eOz1HGyDuCQ6wgnyJNSYdrPa03rtR1zdB"
    crossorigin="anonymous"
></script>

<script src="{{ asset('js/bootstrap.min.js') }}"></script>
</body>
</html>
