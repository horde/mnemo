<?php

declare(strict_types=1);

/**
 * Copyright 2026 The Horde Project (http://www.horde.org/)
 *
 * See the enclosed file LICENSE for license information (LGPL). If you
 * did not receive this file, see http://www.horde.org/licenses/lgpl21.
 */

namespace Horde\Mnemo\Admin;

use Horde\Core\Admin\Resource\AdminResourceException;
use Horde\Injector\Injector;
use Horde\Mnemo\Storage\StorageFactory;

/**
 * Admin adapter for Mnemo's Share and Driver backends.
 *
 * Loads the share driver without globals access
 *
 * @category Horde
 * @package  Mnemo
 * @license  http://www.horde.org/licenses/lgpl21 LGPL 2.1
 */
final class MnemoAdminBackend
{
    private ?\Horde_Core_Share_Driver $shares = null;

    public function __construct(
        /* TODO: Evolve this into injecting the collaborators rather than the injector */
        private readonly Injector $injector,
        private readonly StorageFactory $storage,
    ) {}

    /**
     * The owner to assign when none is given.
     *
     * Admin MCP access is impersonal (a pre-shared token, not a logged-in
     * user): The user is "null" and callers must pass one explicitly if they want to target a specific user.
     * Returning null lets a notepad be created unowned/system-owned rather
     * than silently attributing it to whatever auth state happened to exist.
     */
    public function defaultOwner(): ?string
    {
        return null;
    }

    /**
     * @return array<string, \Horde_Share_Object>
     */
    public function listShares(): array
    {
        try {
            return $this->shares()->listAllShares();
        } catch (\Horde_Share_Exception $e) {
            throw AdminResourceException::internalError('Unable to list Mnemo notepads.', $e);
        }
    }

    public function getShare(string $id): \Horde_Share_Object
    {
        try {
            return $this->shares()->getShare($id);
        } catch (\Horde_Exception_NotFound $e) {
            throw AdminResourceException::notFound("Notepad not found: {$id}", $e);
        } catch (\Horde_Share_Exception $e) {
            throw AdminResourceException::internalError("Unable to retrieve Mnemo notepad: {$id}", $e);
        }
    }

    public function createShare(?string $owner, string $name, string $description): \Horde_Share_Object
    {
        try {
            $share = $this->shares()->newShare(
                $owner,
                strval(new \Horde_Support_Uuid()),
                $name,
            );
            $share->set('desc', $description);
            $this->shares()->addShare($share);

            return $share;
        } catch (\Horde_Share_Exception $e) {
            throw AdminResourceException::internalError('Unable to create Mnemo notepad.', $e);
        }
    }

    public function saveShare(\Horde_Share_Object $share, string $id): void
    {
        try {
            $share->save();
        } catch (\Horde_Exception $e) {
            throw AdminResourceException::internalError("Unable to update Mnemo notepad: {$id}", $e);
        }
    }

    public function deleteNotepad(string $id): void
    {
        $share = $this->getShare($id);

        try {
            $this->driver($id)->deleteAll();
            $this->shares()->removeShare($share);
        } catch (\Mnemo_Exception | \Horde_Share_Exception $e) {
            throw AdminResourceException::internalError("Unable to delete Mnemo notepad: {$id}", $e);
        }
    }

    public function driver(string $notepadId): \Mnemo_Driver
    {
        try {
            return $this->storage->create($notepadId);
        } catch (\Horde\Mnemo\Exception | \Mnemo_Exception $e) {
            throw AdminResourceException::internalError("Unable to open Mnemo notepad: {$notepadId}", $e);
        }
    }

    /**
     * Handle to the Mnemo share system.
     */
    private function shares(): \Horde_Core_Share_Driver
    {
        if ($this->shares === null) {
            try {
                $this->shares = $this->injector
                    ->getInstance('Horde_Core_Factory_Share')
                    ->create('mnemo');
            } catch (\Horde_Exception $e) {
                throw AdminResourceException::internalError(
                    'Unable to initialize the Mnemo share backend.',
                    $e,
                );
            }
        }

        return $this->shares;
    }
}
