<?php

declare(strict_types=1);

namespace Taurus52\LighthouseSubscriptionCallback;

use GraphQL\Error\ClientAware;
use RuntimeException;

final class CallbackRejectedException extends RuntimeException implements ClientAware
{
    public function isClientSafe(): bool
    {
        return true;
    }
}
