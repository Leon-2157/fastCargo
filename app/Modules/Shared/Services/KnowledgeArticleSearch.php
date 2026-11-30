<?php

namespace App\Modules\Shared\Services;

use App\Modules\Shared\Models\KnowledgeArticle;
use Illuminate\Support\Str;

class KnowledgeArticleSearch
{
    public function find(string $message): array
    {
        $tokens = preg_split('/[^\pL\pN]+/u', Str::lower($message), -1, PREG_SPLIT_NO_EMPTY);
        $stopWords = ['about', 'have', 'does', 'what', 'when', 'where', 'which', 'with', 'your', 'this', 'from', 'fastcargo', 'untuk', 'yang', 'saya', 'cara', 'bisa', 'ship', 'next', 'shipment', 'booking'];
        $terms = array_slice(array_unique(array_filter($tokens ?: [], fn ($term) => mb_strlen($term) > 2 && ! in_array($term, $stopWords, true))), 0, 12);
        if ($terms === []) {
            return [];
        }

        return KnowledgeArticle::where('is_published', true)
            ->where(function ($query) use ($terms): void {
                foreach ($terms as $term) {
                    $query->orWhere('title', 'like', '%'.$term.'%')->orWhere('body_markdown', 'like', '%'.$term.'%');
                }
            })->limit(100)->get()->sortByDesc(function (KnowledgeArticle $article) use ($terms): int {
                $title = Str::lower($article->title);
                $text = Str::lower($article->body_markdown);

                return array_sum(array_map(fn ($term) => 4 * (int) str_contains($title, $term) + (int) str_contains($text, $term), $terms));
            })->take(3)->map(fn (KnowledgeArticle $article): array => [
                'title' => $article->title,
                'excerpt' => Str::limit(trim(strip_tags(Str::markdown($article->body_markdown, ['html_input' => 'strip', 'allow_unsafe_links' => false]))), 400),
                'url' => route('landing.help').'#'.$article->slug,
            ])->values()->all();
    }
}
