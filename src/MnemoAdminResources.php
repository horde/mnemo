<?php

declare(strict_types=1);

/**
 * Copyright 2026 The Horde Project (http://www.horde.org/)
 *
 * See the enclosed file LICENSE for license information (LGPL). If you
 * did not receive this file, see http://www.horde.org/licenses/lgpl21.
 */

namespace Horde\Mnemo;

use Horde\Core\Admin\Resource\AdminResourceProvider;
use Horde\Core\Admin\Resource\AdminResourceProviderBundle as AdminResourceProviderBundleContract;
use Horde\Injector\Injector;
use Horde\Mnemo\Admin\NoteProvider;
use Horde\Mnemo\Admin\NotepadProvider;

/**
 * Mnemo's admin resource providers.
 *
 * The admin MCP endpoint in horde/base exposes these.
 * A user-accessible endpoint would need to have ACL checks implemented.
 *
 * @category Horde
 * @package  Mnemo
 * @license  http://www.horde.org/licenses/lgpl21 LGPL 2.1
 */
final class MnemoAdminResources implements AdminResourceProviderBundleContract
{
    public function __construct(
        private readonly Injector $injector,
    ) {}

    /**
     * @return list<AdminResourceProvider>
     */
    public function providers(): array
    {
        return [
            $this->injector->get(NotepadProvider::class),
            $this->injector->get(NoteProvider::class),
        ];
    }
}
