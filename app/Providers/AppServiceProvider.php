<?php

namespace App\Providers;

use App\Models\PengajuanKompen;
use App\Policies\PengajuanPolicy;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Once;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Nama model tidak sama dengan nama policy, jadi didaftarkan eksplisit
        Gate::policy(PengajuanKompen::class, PengajuanPolicy::class);

        // Semua daftar memakai satu tampilan navigasi halaman buatan sendiri.
        // Tampilan bawaan Laravel memakai kelas Tailwind yang tidak ada di proyek ini,
        // sehingga ikon panahnya tampil raksasa dan merusak tata letak.
        Paginator::defaultView('partials.pagination');
        Paginator::defaultSimpleView('partials.pagination');

        // once() dipakai untuk memo periode aktif; bersihkan di akhir request agar
        // request berikutnya (dan tes) tidak memakai periode yang sudah berubah.
        Event::listen(RequestHandled::class, fn () => Once::flush());
    }
}
