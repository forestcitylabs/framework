<?php

declare(strict_types=1);

/*
 * This file is part of the Forest City Labs Framework package.
 * (c) Forest City Labs <https://forestcitylabs.ca/>
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace ForestCityLabs\Framework\Session;

use Dflydev\FigCookies\Modifier\SameSite;
use Dflydev\FigCookies\SetCookie;

/**
 * How the session cookie is named and set.
 *
 * A secure cookie gets the __Host- prefix, so it must be sent over HTTPS
 * with Path=/ and no Domain, and a sibling subdomain cannot plant one.
 * Decide $secure from configuration, not from the request scheme, because
 * TLS often ends at a proxy.
 */
final class SessionCookie
{
    public function __construct(
        private string $name = 'sid',
        private bool $secure = true,
        private string $sameSite = 'Lax',
    ) {
    }

    public function getName(): string
    {
        return $this->secure ? '__Host-' . $this->name : $this->name;
    }

    public function create(string $value): SetCookie
    {
        return $this->base()->withValue($value);
    }

    /**
     * An expired cookie with the same attributes, so the browser removes it.
     */
    public function expire(): SetCookie
    {
        return $this->base()->expire();
    }

    private function base(): SetCookie
    {
        return SetCookie::create($this->getName())
            ->withPath('/')
            ->withSecure($this->secure)
            ->withHttpOnly()
            ->withSameSite(SameSite::fromString($this->sameSite));
    }
}
