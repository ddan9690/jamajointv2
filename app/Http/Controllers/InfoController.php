<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;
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

    public function sitemap(): Response
    {
        $urls = [
            ['loc' => url('/about'), 'changefreq' => 'monthly', 'priority' => '0.9'],
            ['loc' => url('/faq'), 'changefreq' => 'monthly', 'priority' => '0.8'],
            ['loc' => url('/login'), 'changefreq' => 'monthly', 'priority' => '0.7'],
            ['loc' => url('/register'), 'changefreq' => 'monthly', 'priority' => '0.7'],
            ['loc' => url('/privacy-policy'), 'changefreq' => 'yearly', 'priority' => '0.5'],
            ['loc' => url('/terms'), 'changefreq' => 'yearly', 'priority' => '0.5'],
        ];

        $lastmod = now()->toDateString();

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($urls as $item) {
            $xml .= "  <url>\n";
            $xml .= '    <loc>' . e($item['loc']) . "</loc>\n";
            $xml .= "    <lastmod>{$lastmod}</lastmod>\n";
            $xml .= "    <changefreq>{$item['changefreq']}</changefreq>\n";
            $xml .= "    <priority>{$item['priority']}</priority>\n";
            $xml .= "  </url>\n";
        }
        $xml .= '</urlset>';

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
