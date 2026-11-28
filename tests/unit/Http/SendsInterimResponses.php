<?php

/*
 * This file is part of datlechin/flarum-link-preview.
 *
 * Copyright (c) 2026 Ngo Quoc Dat.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace Datlechin\LinkPreview\Tests\unit\Http;

use Generator;
use Symfony\Component\HttpClient\AsyncDecoratorTrait;
use Symfony\Component\HttpClient\Chunk\InformationalChunk;
use Symfony\Component\HttpClient\Response\AsyncResponse;
use Symfony\Contracts\HttpClient\ChunkInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

final class SendsInterimResponses implements HttpClientInterface
{
    use AsyncDecoratorTrait {
        AsyncDecoratorTrait::__construct as private decorate;
    }

    /** @param list<int> $statuses */
    public function __construct(HttpClientInterface $client, private readonly array $statuses)
    {
        $this->decorate($client);
    }

    public function request(string $method, string $url, array $options = []): ResponseInterface
    {
        $statuses = $this->statuses;

        return new AsyncResponse($this->client, $method, $url, $options, static function (ChunkInterface $chunk) use ($statuses): Generator {
            if ($chunk->getError() === null && $chunk->isFirst()) {
                foreach ($statuses as $status) {
                    yield new InformationalChunk($status, ['link' => ['</app.css>; rel=preload; as=style']]);
                }
            }

            yield $chunk;
        });
    }
}
