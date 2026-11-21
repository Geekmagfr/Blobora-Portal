<?php

declare(strict_types=1);

namespace PortailAsso\Core\Infrastructure\Identite\Oauth;

use League\OAuth2\Server\Entities\ScopeEntityInterface;
use League\OAuth2\Server\Entities\Traits\EntityTrait;
use League\OAuth2\Server\Entities\Traits\ScopeTrait;

final class PorteeOidc implements ScopeEntityInterface
{
    use EntityTrait;
    use ScopeTrait;

    public function __construct(string $identifiant)
    {
        $this->setIdentifier($identifiant);
    }
}
