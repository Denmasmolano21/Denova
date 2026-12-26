<?php

declare(strict_types=1);

use Denova\Core\Request;

/**
 * REST API controller for the DENOVA Mini Blog showcase.
 * Demonstrates Route Groups + [PostController::class, 'method'] binding
 * and Query Builder joins/groupBy/having.
 */
class PostController
{
    public function index(Request $request): void
    {
        $page = max(1, (int) $request->input('page', 1));
        $perPage = max(1, min(50, (int) $request->input('per_page', 10)));

        $result = DatabaseQuery('posts')
            ->select(
                'posts.id',
                'posts.slug',
                'posts.title',
                'posts.body',
                'posts.created_at',
                'users.name AS author_name'
            )
            ->leftJoin('users', 'posts.author_id', '=', 'users.id')
            ->where('posts.published', 1)
            ->orderBy('posts.id', 'DESC')
            ->paginate($page, $perPage);

        ApiPaginate(
            $result['items'],
            $result['total'],
            $result['page'],
            $result['per_page'],
            'Posts retrieved'
        );
    }

    public function show(Request $request): void
    {
        $slug = (string) ($request->param('slug') ?? '');
        $post = DatabaseQuery('posts')
            ->select(
                'posts.id',
                'posts.slug',
                'posts.title',
                'posts.body',
                'posts.created_at',
                'users.name AS author_name'
            )
            ->leftJoin('users', 'posts.author_id', '=', 'users.id')
            ->where('posts.slug', $slug)
            ->where('posts.published', 1)
            ->first();

        if ($post === null) {
            ApiError('Post not found.', 404);
            return;
        }

        ApiSuccess($post, 'Post retrieved');
    }

    public function authors(Request $request): void
    {
        $minPosts = max(1, (int) $request->input('min_posts', 1));

        $authors = DatabaseQuery('users')
            ->select(
                'users.id',
                'users.name',
                'COUNT(posts.id) AS post_count'
            )
            ->leftJoin('posts', 'posts.author_id', '=', 'users.id')
            ->groupBy('users.id', 'users.name')
            ->having('COUNT(posts.id)', '>=', $minPosts)
            ->orderBy('post_count', 'DESC')
            ->get();

        ApiSuccess($authors, 'Active authors retrieved');
    }
}
