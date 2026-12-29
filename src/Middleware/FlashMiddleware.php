<?php

declare(strict_types=1);

/*
 * This file is part of the Forest City Labs Framework package.
 * (c) Forest City Labs <https://forestcitylabs.ca/>
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace ForestCityLabs\Framework\Middleware;

use ForestCityLabs\Framework\Session\Flash;
use ForestCityLabs\Framework\Session\Session;
use LogicException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

class FlashMiddleware implements MiddlewareInterface
{
    private const FLASH_ATTRIBUTE = '_flash';

    public function process(
        ServerRequestInterface $request,
        RequestHandlerInterface $handler
    ): ResponseInterface {
        $session = Session::fromRequest($request);
        if (null === $session) {
            throw new LogicException('Session middleware is required for flash middlewares.');
        }

        $stored = $session->getValue(self::FLASH_ATTRIBUTE);
        $flash = new Flash(is_array($stored) ? $stored : []);

        $response = $handler->handle($request->withAttribute(self::FLASH_ATTRIBUTE, $flash));

        // Keep unread messages for the next request.
        if ($flash->isEmpty()) {
            $session->removeValue(self::FLASH_ATTRIBUTE);
        } else {
            $session->setValue(self::FLASH_ATTRIBUTE, $flash->toArray());
        }

        return $response;
    }

    public static function getFlashFromRequest(ServerRequestInterface $request): Flash
    {
        return $request->getAttribute(self::FLASH_ATTRIBUTE);
    }
}
