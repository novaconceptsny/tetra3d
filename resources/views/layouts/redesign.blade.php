<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8" />
    <meta http-equiv="X-UA-Compatible" content="IE=edge" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="_token" content="{{ csrf_token() }}">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <!-- App favicons -->
    @include('backend.includes.partial.favicon')
    <title>{{ config('app.name') }}</title>
    @stack('meta')
    <!-- bootstrap css link  -->
    <link rel="stylesheet" href="{{ asset('css/bootstrap.min.css') }}" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.2.1/css/all.min.css"
        integrity="sha512-MV7K8+y+gLIBoVD59lQIYicR65iaqukzvf/nwasF0nqhPay5w/9lJmVM2hMDcnK1OnMGCdVK+iQrJ7lzPJQd1w=="
        crossorigin="anonymous" referrerpolicy="no-referrer" />
    <!-- own css file  -->
    <link rel="stylesheet" href="{{ asset('css/custom.css') }}" />

    <link rel="stylesheet" href="{{ asset('redesign/css/style.css') }}" />
    <link rel="stylesheet" href="{{ asset('backend/css/icons.css') }}" />
    <!-- font awesome cdn links -->

    <link href="{{ asset('vendor/toastr/toastr.min.css') }}" rel="stylesheet" />
    <link rel="stylesheet" href="{{ asset('vendor/wire-elements-pro/css/bootstrap-overlay-component.css') }}">

    <script src="{{ asset('js/jquery.min.js') }}"></script>
    @yield('styles')
    @stack('styles')
    @livewireStyles
</head>

<body>

    @include('include.common.header')

    <main id="site__body" style="margin-top: 49px">
        @yield('content')
        @yield('modellist')
        <livewire:modals.base-modal />

        <div class="modal fade" id="tourMapModal" tabindex="-1">
            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-xl">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">Tour Map</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        @if(isset($tour))
                            <livewire:tour-map
                                :tour="$tour"
                                :spot="$spot"
                                :layout-id="request('layout_id')"
                                :shared_tour_id="$shared_tour_id ?? null"
                                :is-shared="Route::is('shared-tours.show')"
                            />
                        @endif
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-primary c-btn-primary"
                            data-bs-dismiss="modal">Close</button>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <!-- bootstrap script links -->
    <script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.10.2/dist/umd/popper.min.js"
        integrity="sha384-7+zCNj/IqJ95wo16oMtfsKbZ9ccEh31eOz1HGyDuCQ6wgnyJNSYdrPa03rtR1zdB"
        crossorigin="anonymous"></script>
    <script src="{{ asset('js/bootstrap.min.js') }}"></script>


    <script src="{{ asset('vendor/toastr/toastr.min.js') }}"></script>

    <script>
        toastr.options = {
            "positionClass": "toast-bottom-right",
        }
        @php($notifications = array('error', 'success', 'warning', 'info'))
        @foreach($notifications as $notification)
        @if(session()->has($notification))
        @php($message = session()->get($notification))
            {{ "toastr." . $notification }}{!! "('" !!}{{ __($message) }}{!! "')" !!}
        @endif
        @endforeach
    </script>
    <script>
        $(function () {
            let url = window.location.href;

            $('#navbarNav .nav-item').each(function () {
                let $link = $(this).find("a:first-child");

                if ($link.attr('href').replace(/\/+$/, '') === url.replace(/\/+$/, '')) {
                    $link.addClass('active');
                }
            })

            $('body').on('click', '.clipboard-copy', function ($event) {
                let $clipboardContainer = $(this).closest('.clipboard-container');
                let $clipboardText = $clipboardContainer.find('.clipboard-text');
                let textToCopy = $clipboardText.val();
                $clipboardText.select();
                document.execCommand("copy");
            });
        })
    </script>

    @php
        // The surface editor modules (public/canvas/*.js) are imported with plain relative URLs and the
        // server sends no Cache-Control, so browsers kept using old copies after a deploy. Map each module
        // to a URL with its file time, so a changed file is always downloaded again.
        $importMap = [
            'three'        => 'https://unpkg.com/three@0.161.0/build/three.module.js',
            'three/addons/' => 'https://unpkg.com/three@0.161.0/examples/jsm/',
        ];
        foreach (['CanvasManager.js', 'ArtSelection.js', 'CanvasApi.js'] as $canvasModule) {
            $canvasModulePath = public_path("canvas/{$canvasModule}");
            if (is_file($canvasModulePath)) {
                $importMap[asset("canvas/{$canvasModule}")] = asset("canvas/{$canvasModule}") . '?v=' . filemtime($canvasModulePath);
            }
        }
    @endphp
    <script type="importmap">
        {!! json_encode(['imports' => $importMap], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) !!}
</script>

    {{-- Wire Elements Pro: needed for the project "Enter" slide-over and layout modals.
         Guarded so the page still loads if the package isn't installed yet. --}}
    @if (class_exists(\WireElements\Pro\Components\SlideOver\SlideOver::class))
        @livewire('modal-pro')
        @livewire('slide-over-pro')
    @endif

    @yield('scripts')
    @livewireScripts

    @stack('scripts')

    @mediaLibraryScripts
    <script src="{{ asset('js/modals.js') }}"></script>
    <script>
        Livewire.on('flashNotification', (event) => {
            let type = event.type ? event.type : 'success';
            toastr[type](event.message)
        });
    </script>

    <!-- Map script -->
    <script src="{{ asset('js/map.js') }}"></script>

    @yield('livewire-scripts')

    <script src="{{ asset('vendor/wire-elements-pro/js/overlay-component.js') }}"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/@alpinejs/intersect@3.x.x/dist/cdn.min.js"></script>
</body>

</html>
