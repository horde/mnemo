<?php

declare(strict_types=1);
/**
 * Mnemo configuration class
 *
 * Provides access to the Mnemo configuration settings.
 *
 * Old pattern: globals $conf; $somethingDetail = $conf['something']['detail']; *
 * New pattern: $config = $injector->get(MnemoConfig::class); $somethingDetail = $config->get('something.detail');
 *
 * Prefer DI over instantiating $config in your code.
 */

namespace Horde\Mnemo;

use Horde\Core\Config\State;
use Horde\Injector\Attribute\Factory;

#[Factory(factory: MnemoConfigFactory::class, method: 'create')]
class MnemoConfig extends State {}
