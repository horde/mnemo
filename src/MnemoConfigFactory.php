<?php

declare(strict_types=1);
/**
 * Mnemo configuration class factory
 *
 * Creates instances of the MnemoConfig class.
 *
 * Old pattern: globals $conf; $somethingDetail = $conf['something']['detail']; *
 * New pattern: $config = $injector->get(MnemoConfig::class); $somethingDetail = $config->get('something.detail');
 *
 * Prefer DI over instantiating $config in your code.
 */

namespace Horde\Mnemo;

use Horde\Core\Config\ConfigLoader;
use Horde\Injector\Injector;

class MnemoConfigFactory
{
    public function __construct(private Injector $injector) {}

    public function create(): MnemoConfig
    {
        $state = $this->injector->get(ConfigLoader::class)->load('mnemo');
        return new MnemoConfig($state->toArray());
    }
}
