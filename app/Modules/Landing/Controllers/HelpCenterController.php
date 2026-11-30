<?php

namespace App\Modules\Landing\Controllers;

use App\Modules\Shared\Models\KnowledgeArticle;

class HelpCenterController
{
    public function index()
    {
        return view('landing.help', [
            'articles' => KnowledgeArticle::where('is_published', true)->orderBy('category')->orderBy('title')->get(),
        ]);
    }
}
