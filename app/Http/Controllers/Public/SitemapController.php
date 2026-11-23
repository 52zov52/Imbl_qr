<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Page;
use Illuminate\Http\Response;

final class SitemapController extends Controller
{
    public function index(): Response
    {
        $pages = Page::query()
            ->catalogVisible()
            ->select(['id', 'public_id', 'title', 'updated_at'])
            ->orderBy('id')
            ->get();

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
            .'<url><loc>'.e(url('/')).'</loc><changefreq>daily</changefreq><priority>1.0</priority></url>'
            .'<url><loc>'.e(route('catalog')).'</loc><changefreq>daily</changefreq><priority>0.9</priority></url>';

        foreach ($pages as $page) {
            $xml .= '<url>'
                .'<loc>'.e($page->publicUrl()).'</loc>'
                .'<lastmod>'.e(optional($page->updated_at)->toAtomString() ?? '').'</lastmod>'
                .'<changefreq>weekly</changefreq>'
                .'<priority>0.7</priority>'
                .'</url>';
        }

        $xml .= '</urlset>';

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
