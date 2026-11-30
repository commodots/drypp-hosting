<?php

namespace App\Http\Controllers;

use App\Models\HostingPackage;
use Illuminate\Http\Request;

class PublicSiteController extends Controller
{
    public function home()
    {
        $packages = HostingPackage::query()->where('is_active', true)
            ->whereNotNull('whm_package_name')->where('whm_package_name', '!=', '')
            ->orderBy('price_ngn')->get();
        return view('public.home', compact('packages'));
    }

    public function services()
    {
        $packages = HostingPackage::query()->where('is_active', true)
            ->whereNotNull('whm_package_name')->where('whm_package_name', '!=', '')
            ->orderBy('price_ngn')->get();
        return view('public.services', compact('packages'));
    }
}
