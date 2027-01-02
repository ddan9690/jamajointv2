<?php

namespace App\Http\Controllers;

use Inertia\Inertia;

class InfoController extends Controller
{
    public function about()
    {
        return Inertia::render('Info/About');
    }

    public function faq()
    {
        return Inertia::render('Info/Faq');
    }

    public function privacy()
    {
        return Inertia::render('Info/PrivacyPolicy');
    }

    public function terms()
    {
        return Inertia::render('Info/Terms');
    }
}
