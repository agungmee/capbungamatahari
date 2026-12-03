<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsJson;
use App\Models\Page;
use Illuminate\Routing\Controller;

class PageController extends Controller
{
    use RespondsJson;

    public function show(string $slug)
    {
        $page = Page::where('slug', $slug)->firstOrFail();

        return $this->ok([
            'slug' => $page->slug,
            'title' => $page->title,
            'body' => $page->body,
        ]);
    }
}
