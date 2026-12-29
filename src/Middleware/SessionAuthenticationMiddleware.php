<?php

declare(strict_types=1);

/*
 * This file is part of the Forest City Labs Framework package.
 * (c) Forest City Labs <https://forestcitylabs.ca/>
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace ForestCityLabs\Framework\Middleware;

use ForestCityLabs\Framework\Security\Manager\AccessTokenManagerInterface;
use ForestCityLabs\Framework\Session\Session;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Authenticates a request from an access token string kept in the session.
 *
 * The token is looked up on every request, so revoking it takes effect
 * immediately.
 */
class SessionAuthenticationMiddleware extends AbstractAuthenticationMiddleware
{
    public function __construct(
        private AccessTokenManagerInterface $token_manager,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $token = Session::fromRequest($request)?->getValue(self::TOKEN_ATTRIBUTE);
        if (!is_string($token)) {
            return $handler->handle($request);
        }

        $access_token = $this->token_manager->findAccessToken($token);
        if (null === $access_token) {
            return $handler->handle($request);
        }

        return $handler->handle($this->dispatchRequestWithToken($request, $access_token));
    }
}
