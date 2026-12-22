<?php

/*
 * This file is part of datlechin/flarum-link-preview.
 *
 * Copyright (c) 2026 Ngo Quoc Dat.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace Datlechin\LinkPreview\Internal\Cards;

use Carbon\Carbon;
use Datlechin\LinkPreview\Internal\Card;
use Datlechin\LinkPreview\Internal\MatchedRoute;
use Datlechin\LinkPreview\Internal\Meta;
use Datlechin\LinkPreview\Internal\RouteCard;
use Flarum\Api\Client;
use Flarum\Extension\ExtensionManager;
use Flarum\Tags\Tag;
use Flarum\User\User;
use Illuminate\Support\Arr;

final class DiscussionCard implements RouteCard
{
    private const MAX_DESCRIPTION_LENGTH = 400;

    public function __construct(private ExtensionManager $extensions, private Client $api)
    {
    }

    public function card(MatchedRoute $route, User $actor): ?Card
    {
        $id = (int) $route->parameter('id');
        $document = $this->fetch($id, $actor);

        $post = Arr::get($document, 'data.0.attributes');
        $discussion = self::included($document, 'discussions');
        $title = $discussion['title'] ?? null;

        // An extension may let the reader know of a discussion, but not what it is about.
        if (! is_array($post) || ! is_string($title) || $title === '') {
            return null;
        }

        $meta = array_map(Meta::text(...), $this->tagNames($id, $actor));

        $author = self::included($document, 'users')['username'] ?? null;

        if (is_string($author) && $author !== '') {
            $meta[] = Meta::user($author);
        }

        $comments = $discussion['commentCount'] ?? null;
        $createdAt = $discussion['createdAt'] ?? null;

        if (is_int($comments)) {
            $meta[] = Meta::count('datlechin-link-preview.forum.meta.replies', max(0, $comments - 1));
        }

        if (is_string($createdAt)) {
            $meta[] = Meta::date(Carbon::parse($createdAt));
        }

        return new Card(
            title: $title,
            description: self::excerpt($post),
            meta: $meta,
        );
    }

    /**
     * Asks the API as the reader, so that what other extensions hide from them stays hidden.
     * Posts are listed instead of showing the discussion, which would count as a view.
     */
    private function fetch(int $id, User $actor): array
    {
        $response = $this->api
            ->withActor($actor)
            ->withQueryParams([
                'filter' => ['discussion' => (string) $id],
                'include' => 'discussion,discussion.user',
                'fields' => [
                    'posts' => 'number,contentHtml,discussion',
                    'discussions' => 'title,commentCount,createdAt,user',
                    'users' => 'username',
                ],
                'page' => ['limit' => '1'],
            ])
            ->get('/posts');

        if ($response->getStatusCode() !== 200) {
            return [];
        }

        $document = json_decode((string) $response->getBody(), true);

        return is_array($document) ? $document : [];
    }

    private static function included(array $document, string $type): array
    {
        $included = $document['included'] ?? null;

        foreach (is_array($included) ? $included : [] as $resource) {
            if (is_array($resource) && ($resource['type'] ?? null) === $type) {
                $attributes = $resource['attributes'] ?? null;

                return is_array($attributes) ? $attributes : [];
            }
        }

        return [];
    }

    private static function excerpt(array $post): ?string
    {
        $html = $post['contentHtml'] ?? null;

        if (($post['number'] ?? null) !== 1 || ! is_string($html)) {
            return null;
        }

        $plain = self::plainText($html);

        return $plain === '' ? null : mb_substr($plain, 0, self::MAX_DESCRIPTION_LENGTH);
    }

    private static function plainText(string $html): string
    {
        $html = preg_replace('~<(script|style)\b.*?</\1>~is', '', $html) ?? '';
        $html = preg_replace('~<br\b[^>]*>|</(?:p|div|li|h[1-6]|blockquote|pre|t[dhr])>~i', '$0 ', $html) ?? '';
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }

    private function tagNames(int $discussionId, User $actor): array
    {
        if (! $this->extensions->isEnabled('flarum-tags')) {
            return [];
        }

        $names = [];

        $query = Tag::whereVisibleTo($actor)
            ->join('discussion_tag', 'discussion_tag.tag_id', '=', 'tags.id')
            ->where('discussion_tag.discussion_id', $discussionId)
            ->orderBy('tags.position');

        foreach ($query->get(['tags.name']) as $tag) {
            $names[] = $tag->name;
        }

        return $names;
    }
}
