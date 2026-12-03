<?php

declare(strict_types=1);

/**
 * Copyright 2026 The Horde Project (http://www.horde.org/)
 *
 * See the enclosed file LICENSE for license information (LGPL). If you
 * did not receive this file, see http://www.horde.org/licenses/lgpl21.
 */

namespace Horde\Mnemo\Admin;

use Horde\Core\Admin\Resource\AdminResourceDescriptor;
use Horde\Core\Admin\Resource\AdminResourceException;
use Horde\Core\Admin\Resource\AdminResourceProvider;

/**
 * Admin resource provider for Mnemo notepads.
 *
 * This could be much more shallow if we had a more expressive domain level notepad manager
 *
 * @category Horde
 * @package  Mnemo
 * @license  http://www.horde.org/licenses/lgpl21 LGPL 2.1
 */
final class NotepadProvider implements AdminResourceProvider
{
    public function __construct(
        private readonly MnemoAdminBackend $backend,
    ) {}

    private const SCHEMA = [
        '$schema' => 'https://json-schema.org/draft/2020-12/schema',
        'type' => 'object',
        'x-horde-resource' => [
            'type' => 'mnemo.notepad',
            'version' => 'v1',
            'identity' => ['id'],
            'searchFields' => ['name', 'owner'],
        ],
        'properties' => [
            'id' => [
                'type' => 'string',
                'description' => 'Notepad identifier',
                'x-horde-modifiable' => false,
            ],
            'name' => [
                'type' => 'string',
                'description' => 'Notepad display name',
                'x-horde-searchable' => true,
                'x-horde-creatable' => true,
                'x-horde-modifiable' => true,
            ],
            'description' => [
                'type' => 'string',
                'description' => 'Notepad description',
                'x-horde-creatable' => true,
                'x-horde-modifiable' => true,
            ],
            'owner' => [
                'type' => ['string', 'null'],
                'description' => 'Owning user',
                'x-horde-searchable' => true,
                'x-horde-creatable' => true,
            ],
        ],
        'required' => ['id', 'name'],
    ];

    public function type(): string
    {
        return 'mnemo.notepad';
    }

    public function descriptor(): AdminResourceDescriptor
    {
        return new AdminResourceDescriptor(
            type: 'mnemo.notepad',
            operations: ['list', 'get', 'create', 'update', 'delete', 'search'],
            identity: ['id'],
            searchFields: ['name', 'owner'],
            schema: self::SCHEMA,
            description: 'Mnemo notepad',
        );
    }

    public function list(array $params): array
    {
        $items = array_map(
            fn($share) => $this->represent($share),
            $this->backend->listShares(),
        );

        return $this->paginate($items, $params);
    }

    public function get(string $id): array
    {
        return $this->represent($this->backend->getShare($id));
    }

    public function create(array $data): array
    {
        $name = $data['name'] ?? null;
        if (!is_string($name) || trim($name) === '') {
            throw AdminResourceException::invalidRequest(
                'Creating a notepad requires a nonempty name.'
            );
        }

        $defaultOwner = $this->backend->defaultOwner();
        $owner = array_key_exists('owner', $data)
            ? $data['owner']
            : $defaultOwner;
        if ($owner !== null && !is_string($owner)) {
            throw AdminResourceException::invalidRequest(
                'Notepad owner must be a username or null.'
            );
        }

        $share = $this->backend->createShare(
            $owner,
            $name,
            (string) ($data['description'] ?? ''),
        );

        return $this->represent($share);
    }

    public function update(string $id, array $patch): array
    {
        $share = $this->backend->getShare($id);
        if (array_key_exists('name', $patch)) {
            if (!is_string($patch['name']) || trim($patch['name']) === '') {
                throw AdminResourceException::invalidRequest(
                    'Notepad name must be a non-empty string.'
                );
            }
            $share->set('name', $patch['name']);
        }
        if (array_key_exists('description', $patch)) {
            if (!is_string($patch['description'])) {
                throw AdminResourceException::invalidRequest(
                    'Notepad description must be a string.'
                );
            }
            $share->set('desc', $patch['description']);
        }

        $this->backend->saveShare($share, $id);

        return $this->represent($share);
    }

    public function delete(string $id): void
    {
        $this->backend->deleteNotepad($id);
    }

    public function search(array $filter): array
    {
        $items = [];
        foreach ($this->backend->listShares() as $share) {
            $item = $this->represent($share);
            if ($this->matches($item, $filter)) {
                $items[] = $item;
            }
        }

        return ['items' => $items];
    }

    private function represent(\Horde_Share_Object $share): array
    {
        return [
            'id' => (string) $share->getName(),
            'name' => (string) $share->get('name'),
            'description' => (string) ($share->get('desc') ?? ''),
            'owner' => $share->get('owner'),
        ];
    }

    private function matches(array $item, array $filter): bool
    {
        foreach (['name', 'owner'] as $field) {
            if (!isset($filter[$field]) || $filter[$field] === '') {
                continue;
            }
            if (stripos((string) ($item[$field] ?? ''), (string) $filter[$field]) === false) {
                return false;
            }
        }

        return true;
    }

    private function paginate(array $items, array $params): array
    {
        $total = count($items);
        $page = max(1, (int) ($params['page'] ?? 1));
        $perPage = max(1, (int) ($params['perPage'] ?? 50));
        $pageItems = array_slice($items, ($page - 1) * $perPage, $perPage);

        return [
            'items' => $pageItems,
            'pagination' => [
                'total' => $total,
                'page' => $page,
                'perPage' => $perPage,
                'hasNext' => $page * $perPage < $total,
                'hasPrev' => $page > 1,
            ],
        ];
    }
}
