<?php

declare(strict_types=1);

/**
 * DENOVA Migration: create_posts_table
 */
return [
    'up' => function (): void {
        DatabaseSchemaCreate('posts', [
            'id' => 'id',
            'author_id' => 'integer',
            'slug' => 'string:180|unique',
            'title' => 'string:200',
            'body' => 'text',
            'published' => 'boolean|default:true',
            'created_at' => 'datetime',
        ]);
    },
    'down' => function (): void {
        DatabaseSchemaDrop('posts');
    },
];
