<?php

declare(strict_types=1);

/**
 * Copyright 2026 The Horde Project (http://www.horde.org/)
 *
 * See the enclosed file LICENSE for license information (LGPL). If you
 * did not receive this file, see http://www.horde.org/licenses/lgpl21.
 */

namespace Horde\Mnemo\Storage;

use Horde\Core\Config\ConfigLoader;
use Horde\Injector\Injector;
use Horde\Mnemo\Exception;
use Horde\Mnemo\MnemoConfig;
use Mnemo_Driver;

/**
 * DI ready factory for Mnemo note storage drivers.
 *
 * Resolves the storage driver from injected configuration (MnemoConfig for
 * the mnemo storage block, horde conf for the shared sql block and umask)
 * and the injector for shared backends.
 *
 * Reads no request globals and does not require the mnemo app
 * to be the current pushed app
 *
 * @category Horde
 * @package  Mnemo
 * @license  http://www.horde.org/licenses/lgpl21 LGPL 2.1
 */
final class StorageFactory
{
    /**
     * @var array<string, Mnemo_Driver>
     */
    private array $instances = [];

    public function __construct(
        private readonly MnemoConfig $config,
        private readonly ConfigLoader $configLoader,
        private readonly Injector $injector,
    ) {}

    /**
     * Create (or return a cached) storage driver for a notepad.
     *
     * @param string $notepadId The notepad (share) id, '' for none.
     *
     * @throws Exception If the driver is unconfigured or its class is missing.
     */
    public function create(string $notepadId = ''): Mnemo_Driver
    {
        if (isset($this->instances[$notepadId])) {
            return $this->instances[$notepadId];
        }

        $driver = $this->config->get('storage.driver');
        if (!is_string($driver) || $driver === '') {
            throw new Exception('Mnemo storage driver is not configured.');
        }

        $class = 'Mnemo_Driver_' . ucfirst(basename($driver));
        if (!class_exists($class)) {
            throw new Exception(sprintf('Unable to load the definition of %s.', $class));
        }

        $params = $this->driverParams($driver);

        switch ($class) {
            case 'Mnemo_Driver_Sql':
                $params['db'] = $this->sqlAdapter($params);
                break;

            case 'Mnemo_Driver_Kolab':
                $params = [
                    'storage' => $this->injector->getInstance('Horde_Kolab_Storage'),
                ];
                break;
        }

        $instance = new $class($notepadId, $params);
        $this->instances[$notepadId] = $instance;

        return $instance;
    }

    /**
     * Resolve the effective driver params, merging the shared horde driver
     * config (the `sql` block + umask) with mnemo's storage params
     *
     * @return array<string, mixed>
     */
    private function driverParams(string $driver): array
    {
        $horde = $this->configLoader->load('horde');

        $type = strtolower($driver);
        $typeConfig = $horde->get($type);
        $typeConfig = is_array($typeConfig) ? $typeConfig : [];

        $params = $this->config->get('storage.params');
        $params = is_array($params) ? $params : [];

        $umask = $horde->get('umask');
        if ($umask !== null) {
            $params['umask'] = $umask;
        }

        $result = array_merge($typeConfig, $params);

        if ($type === 'sql' && ($params['driverconfig'] ?? null) !== 'horde') {
            if (($params['protocol'] ?? null) === 'unix') {
                unset($result['hostspec'], $result['port']);
            } else {
                unset($result['socket']);
            }
        }

        return $result;
    }

    /**
     * The DB adapter for an SQL driver:
     *
     * The shared horde adapter when the notepad backend uses horde's database
     * Otherwise a dedicated adapter built from the custom params.
     *
     * @param array<string, mixed> $params
     */
    private function sqlAdapter(array $params): object
    {
        if (($params['driverconfig'] ?? null) === 'horde') {
            return $this->injector->get('Horde_Db_Adapter');
        }
        /* TODO: Rewrite this to Horde\Db\ */
        $customParams = $params;
        unset($customParams['driverconfig'], $customParams['table']);

        return $this->injector
            ->get('Horde_Core_Factory_Db')
            ->create('mnemo', $customParams);
    }
}
