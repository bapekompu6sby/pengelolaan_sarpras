@extends('layout.auth_layout')

@section('sidebar')
    @include('layout.sidebar')
@endsection

@section('nav')
    @include('layout.navbar')
@endsection

@section('head')
    <link href="{{ asset('/assets/vendor/libs/fullcalendar/lib/main.min.css') }}" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('/assets/vendor/css/driver.css') }}">
@endsection

@section('content')
    @if (session('success'))
        <x-toast bgColor="bg-success" title="Success">{{ session('success') }}</x-toast>
    @endif
    @if (session('failed'))
        <x-toast bgColor="bg-danger" title="Failed">{{ session('failed') }}</x-toast>
    @endif

    <div class="p-3">

        {{-- Row 1: Kegiatan + Ringkasan Stok (Reusable Partial) --}}
        @include('partials.dashboard_overview')

        {{-- Row 2: Carousel + Kalender --}}
        <div class="row g-3">
            <div class="col-lg-6 mb-4 order-0"> <!-- check if carousel is not empty -->
                @if (count($events) != 0)
                    <div id="carouselExample" class="carousel slide" data-bs-ride="carousel">
                        <div class="carousel-inner">
                            @foreach ($events as $key => $e)
                                <div class="carousel-item {{ $key == 0 ? 'active' : '' }}">
                                    <div class="card">
                                        <div class="d-flex align-items-end row g-3">
                                            <div class="col p-5" style="margin-left: 10px; margin-right: 10px;">
                                                <div class="card-body text-center mx-2">
                                                    <h1 class="text-dark">{{ ucfirst($e->kegiatan) }}</h1>
                                                    <h5 class="card-title text-primary">
                                                        {{ date('d-m-Y', strtotime($e->start)) }} |
                                                        {{ date('d-m-Y', strtotime($e->end)) }}</h5>
                                                    <div class="d-flex justify-content-between">
                                                        <h6 class="text-dark mb-1">{{ $e->instansi }}</h6>
                                                        <h6 class="text-dark mb-1">{{ $e->properties->name }} </h6>
                                                    </div>
                                                    <p class="mb-4 text-start"> <b>Deskripsi: </b> {{ $e->description }}
                                                    </p>
                                                </div> <a href="{{ route('ruangan.detail') }}"
                                                    class="btn btn-primary w-100">Lihat selengkapnya</a>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div> <a class="carousel-control-prev" href="#carouselExample" role="button" data-bs-slide="prev">
                            <span class="carousel-control-prev-icon bg-primary" aria-hidden="true"></span> <span
                                class="visually-hidden">Previous</span> </a> <a class="carousel-control-next"
                            href="#carouselExample" role="button" data-bs-slide="next"> <span
                                class="carousel-control-next-icon bg-primary" aria-hidden="true"></span> <span
                                class="visually-hidden">Next</span> </a>
                    </div>
                @endif
            </div>

            <div class="col-lg-6 mb-4">
                <div class="card">
                    <div class="card-body">
                        <h4 class="text-dark mb-2">
                            <span class="badge bg-label-primary me-2">
                                <i class="bx bx-calendar"></i>
                            </span>
                            Kalender
                        </h4>
                        <div id="calendar"></div>
                    </div>
                </div>
            </div>
        </div>

    </div>
@endsection

@section('script')
    <script src="{{ asset('/assets/vendor/libs/fullcalendar/lib/main.min.js') }}"></script>
    <script src="{{ asset('/assets/vendor/js/driver.js.iife.js') }}"></script>
    <script src="{{ asset('/assets/js/init-driver.js') }}"></script>
    <script>
        const getEvents = async () => {
            const res = await fetch('/api/events');
            return await res.json();
        };

        document.addEventListener('DOMContentLoaded', async function() {
            const calendarEl = document.getElementById('calendar');
            const isMobile = window.matchMedia("(max-width: 576px)").matches;
            var calendar = new FullCalendar.Calendar(calendarEl, {
                // Nama hari: mobile pendek, desktop panjang
                dayHeaderFormat: isMobile ? {
                        weekday: "short"
                    } // Min, Sen, Sel, Rab, Kam, Jum, Sab
                    :
                    {
                        weekday: "long"
                    },
                locale: 'id',
                initialDate: new Date(),
                events: await getEvents(),
            });
            calendar.render();
        });
    </script>
@endsection
