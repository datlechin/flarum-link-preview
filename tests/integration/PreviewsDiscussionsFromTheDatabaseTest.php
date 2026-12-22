<?php

/*
 * This file is part of datlechin/flarum-link-preview.
 *
 * Copyright (c) 2026 Ngo Quoc Dat.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace Datlechin\LinkPreview\Tests\integration;

use Carbon\Carbon;
use Flarum\Api\Resource\DiscussionResource;
use Flarum\Api\Resource\PostResource;
use Flarum\Api\Schema\Str;
use Flarum\Discussion\Discussion;
use Flarum\Extend;
use Flarum\Http\RequestUtil;
use Flarum\Post\Post;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ServerRequestInterface;
use s9e\TextFormatter\Renderer;

class PreviewsDiscussionsFromTheDatabaseTest extends TestCase
{
    use PreviewsLinks;
    use RetrievesAuthorizedUsers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('datlechin-link-preview');
        $this->isolateTheNetwork();
        $this->setting('forum_title', 'The Cast Iron Club');

        $this->prepareDatabase([
            'users' => [$this->normalUser()],
            Discussion::class => [
                [
                    'id' => 1,
                    'title' => 'Ways to season a cast iron pan',
                    'slug' => 'ways-to-season-a-cast-iron-pan',
                    'created_at' => Carbon::parse('2026-01-01 00:00:00')->toDateTimeString(),
                    'user_id' => 2,
                    'first_post_id' => 1,
                    'comment_count' => 4,
                    'participant_count' => 3,
                    'is_private' => 0,
                ],
                [
                    'id' => 2,
                    'title' => 'Somewhere nobody else is invited',
                    'slug' => 'somewhere-nobody-else-is-invited',
                    'created_at' => Carbon::parse('2026-01-01 00:00:00')->toDateTimeString(),
                    'user_id' => 1,
                    'first_post_id' => 2,
                    'comment_count' => 1,
                    'participant_count' => 1,
                    'is_private' => 1,
                ],
            ],
            Post::class => [
                [
                    'id' => 1,
                    'discussion_id' => 1,
                    'number' => 1,
                    'created_at' => Carbon::parse('2026-01-01 00:00:00')->toDateTimeString(),
                    'user_id' => 2,
                    'type' => 'comment',
                    'content' => '<t><p>Rub it with oil and bake it upside down.</p></t>',
                ],
                [
                    'id' => 2,
                    'discussion_id' => 2,
                    'number' => 1,
                    'created_at' => Carbon::parse('2026-01-01 00:00:00')->toDateTimeString(),
                    'user_id' => 1,
                    'type' => 'comment',
                    'content' => '<t><p>Only for the people already here.</p></t>',
                ],
            ],
        ]);
    }

    #[Test]
    public function a_link_to_a_discussion_is_answered_from_the_database(): void
    {
        $response = $this->preview('http://localhost/d/1-ways-to-season-a-cast-iron-pan');
        $data = $this->data($response);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('discussion', $data['type']);
        $this->assertSame('compact', $data['layout']);
        $this->assertSame('Ways to season a cast iron pan', $data['title']);
        $this->assertStringContainsString('Rub it with oil', (string) $data['description']);
        $this->assertSame('The Cast Iron Club', $data['siteName']);
        $this->assertNull($data['image']);
    }

    #[Test]
    public function what_an_extension_hides_from_the_reader_is_not_in_the_description(): void
    {
        $this->extend((new Extend\Formatter)->render(
            fn (Renderer $renderer, mixed $context, string $xml, ?ServerRequestInterface $request = null): string => $request && ! RequestUtil::getActor($request)->isGuest()
                ? $xml
                : str_replace('bake it upside down', 'log in to read the rest', $xml)
        ));

        $guest = (string) $this->data($this->preview('http://localhost/d/1'))['description'];
        $member = (string) $this->data($this->preview('http://localhost/d/1', ['authenticatedAs' => 2]))['description'];

        $this->assertSame('Rub it with oil and log in to read the rest.', $guest);
        $this->assertSame('Rub it with oil and bake it upside down.', $member);
    }

    #[Test]
    public function what_an_extension_removes_from_the_api_is_not_in_the_card(): void
    {
        $this->extend(
            (new Extend\ApiResource(PostResource::class))
                ->field('contentHtml', fn (Str $field) => $field->get(fn () => '')),
        );

        $data = $this->data($this->preview('http://localhost/d/1'));

        $this->assertSame('Ways to season a cast iron pan', $data['title']);
        $this->assertNull($data['description']);
    }

    #[Test]
    public function a_discussion_whose_title_an_extension_removes_has_no_card(): void
    {
        $this->extend(
            (new Extend\ApiResource(DiscussionResource::class))
                ->field('title', fn (Str $field) => $field->get(fn () => '')),
        );

        $response = $this->preview('http://localhost/d/1');

        $this->assertSame('no_metadata', $this->data($response)['error']);
        $this->assertStringNotContainsString('Rub it with oil', (string) $response->getBody());
    }

    #[Test]
    public function a_reply_does_not_stand_in_for_a_first_post_that_is_hidden(): void
    {
        $this->app();
        $this->database()->table('posts')->where('id', 1)->update(['hidden_at' => Carbon::now()]);
        $this->database()->table('posts')->insert([
            'discussion_id' => 1, 'number' => 2, 'created_at' => Carbon::now(), 'user_id' => 1,
            'type' => 'comment', 'content' => '<t><p>Just a reply.</p></t>',
        ]);

        $data = $this->data($this->preview('http://localhost/d/1'));

        $this->assertSame('Ways to season a cast iron pan', $data['title']);
        $this->assertNull($data['description']);
    }

    #[Test]
    public function the_description_is_the_text_of_the_post_without_its_markup(): void
    {
        $this->app();
        $this->database()->table('posts')->where('id', 1)->update([
            'content' => '<r><p>Salt &amp; <B><s>[b]</s>o<e>[/b]</e></B>il.</p><p>Then<br/>bake.</p></r>',
        ]);

        $this->assertSame('Salt & oil. Then bake.', $this->data($this->preview('http://localhost/d/1'))['description']);
    }

    #[Test]
    public function what_the_card_lists_arrives_as_meta(): void
    {
        $meta = $this->meta($this->data($this->preview('http://localhost/d/1')));

        $this->assertCount(3, $meta, 'no tags here: the tags extension is not enabled');
        $this->assertSame(['type' => 'user', 'text' => 'normal'], $meta[0]);
        $this->assertSame(['type' => 'count', 'key' => 'datlechin-link-preview.forum.meta.replies', 'count' => 3], $meta[1], 'four comments is three replies');
        $this->assertSame('date', $meta[2]['type']);
        $this->assertSameInstant('2026-01-01 00:00:00', $meta[2]['date']);
    }

    #[Test]
    public function the_discussion_object_the_card_used_to_carry_is_gone(): void
    {
        $data = $this->data($this->preview('http://localhost/d/1'));

        $this->assertArrayNotHasKey('discussion', $data);
    }

    #[Test]
    public function the_position_at_the_end_of_the_address_is_ignored(): void
    {
        $data = $this->data($this->preview('http://localhost/d/1-ways-to-season-a-cast-iron-pan/3'));

        $this->assertSame('discussion', $data['type']);
        $this->assertSame('Ways to season a cast iron pan', $data['title']);
    }

    #[Test]
    public function a_discussion_the_reader_cannot_see_has_no_metadata(): void
    {
        $response = $this->preview('http://localhost/d/2');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('no_metadata', $this->data($response)['error']);
        $this->assertStringNotContainsString('nobody else is invited', (string) $response->getBody());
    }

    #[Test]
    public function a_member_who_is_not_in_it_cannot_see_it_either(): void
    {
        $response = $this->preview('http://localhost/d/2', ['authenticatedAs' => 2]);

        $this->assertSame('no_metadata', $this->data($response)['error']);
    }

    #[Test]
    public function nothing_leaves_the_server_for_a_link_to_this_forum(): void
    {
        $data = $this->data($this->preview('http://localhost/d/1'));

        $this->assertSame('discussion', $data['type']);
        $this->assertSame([], $this->web->requested);
    }

    #[Test]
    public function a_discussion_address_carrying_something_that_is_not_an_id_is_not_previewable(): void
    {
        $this->assertSame('not_previewable', $this->data($this->preview('http://localhost/d/twelve'))['error']);
        $this->assertSame('not_previewable', $this->data($this->preview('http://localhost/d/'))['error']);
        $this->assertSame([], $this->web->requested);
    }

    #[Test]
    public function an_internal_address_is_refused_outright_when_the_setting_is_off(): void
    {
        $this->setting('datlechin-link-preview.preview_internal_links', 0);

        $response = $this->preview('http://localhost/d/1-ways-to-season-a-cast-iron-pan');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('not_previewable', $this->data($response)['error']);
        $this->assertSame([], $this->web->requested);
    }

    #[Test]
    public function nothing_leaves_the_server_for_an_internal_address_with_the_setting_off_either(): void
    {
        $this->setting('datlechin-link-preview.preview_internal_links', 0);

        $data = $this->data($this->previewBatch([
            'http://localhost/d/1',
            'http://localhost/u/normal',
            'http://localhost/',
        ]));

        $this->assertSame('not_previewable', $data['http://localhost/d/1']['error']);
        $this->assertSame('not_previewable', $data['http://localhost/u/normal']['error']);
        $this->assertSame('not_previewable', $data['http://localhost/']['error']);
        $this->assertSame([], $this->web->requested);
    }
}
