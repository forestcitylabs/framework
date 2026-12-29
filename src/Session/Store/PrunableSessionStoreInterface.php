<?php

declare(strict_types=1);

/*
 * This file is part of the Forest City Labs Framework package.
 * (c) Forest City Labs <https://forestcitylabs.ca/>
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace ForestCityLabs\Framework\Session\Store;

/**
 * A store whose backend does not remove expired entries by itself.
 *
 * Expired entries already read as missing; pruning only reclaims space.
 * Run it on a schedule, for example with the session:prune command.
 */
interface PrunableSessionStoreInterface extends SessionStoreInterface
{
    /**
     * Remove every expired entry and return how many were removed.
     */
    public function prune(): int;
}
