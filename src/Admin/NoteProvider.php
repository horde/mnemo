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
 * Admin resource provider for Mnemo notes.
 *
 * @category Horde
 * @package  Mnemo
 * @license  http://www.horde.org/licenses/lgpl21 LGPL 2.1
 */
final class NoteProvider implements AdminResourceProvider
{
    public function __construct(
        private readonly MnemoAdminBackend $backend,
    ) {}

    private const SCHEMA = [
        '$schema' => 'https://json-schema.org/draft/2020-12/schema',
        'type' => 'object',
        'x-horde-resource' => [
            'type' => 'mnemo.note',
            'version' => 'v1',
            'identity' => ['id'],
            'searchFields' => ['description', 'notepadId'],
        ],
        'properties' => [
            'id' => [
                'type' => 'string',
                'description' => 'Note UID',
                'x-horde-modifiable' => false,
            ],
            'notepadId' => [
                'type' => 'string',
                'description' => 'Containing notepad identifier',
                'x-horde-creatable' => true,
                'x-horde-modifiable' => true,
                'x-horde-searchable' => true,
            ],
            'description' => [
                'type' => 'string',
                'description' => 'Short description derived from the note body',
                'x-horde-searchable' => true,
            ],
            'body' => [
                'type' => ['string', 'null'],
                'description' => 'Note text; null when encrypted without an available passphrase',
                'x-horde-creatable' => true,
                'x-horde-modifiable' => true,
            ],
            'tags' => [
                'type' => 'array',
                'items' => ['type' => 'string'],
                'x-horde-creatable' => true,
                'x-horde-modifiable' => true,
            ],
            'encrypted' => [
                'type' => 'boolean',
                'description' => 'Whether the note body is encrypted',
            ],
        ],
        'required' => ['id', 'notepadId', 'body'],
    ];

    public function type(): string
    {
        return 'mnemo.note';
    }

    public function descriptor(): AdminResourceDescriptor
    {
        return new AdminResourceDescriptor(
            type: 'mnemo.note',
            operations: ['list', 'get', 'create', 'update', 'delete', 'search'],
            identity: ['id'],
            searchFields: ['description', 'notepadId'],
            schema: self::SCHEMA,
            description: 'Mnemo note',
        );
    }

    public function list(array $params): array
    {
        $items = $this->listNotes(
            isset($params['notepadId']) ? (string) $params['notepadId'] : null,
        );

        $total = count($items);
        $page = max(1, (int) ($params['page'] ?? 1));
        $perPage = max(1, (int) ($params['perPage'] ?? 50));

        return [
            'items' => array_slice($items, ($page - 1) * $perPage, $perPage),
            'pagination' => [
                'total' => $total,
                'page' => $page,
                'perPage' => $perPage,
                'hasNext' => $page * $perPage < $total,
                'hasPrev' => $page > 1,
            ],
        ];
    }

    public function get(string $id): array
    {
        $note = $this->findNote($id);

        return $this->represent($note['memo']);
    }

    public function create(array $data): array
    {
        $notepadId = $data['notepadId'] ?? null;
        $body = $data['body'] ?? null;
        if (!is_string($notepadId) || $notepadId === '') {
            throw AdminResourceException::invalidRequest(
                'Creating a note requires a notepadId.'
            );
        }
        if (!is_string($body)) {
            throw AdminResourceException::invalidRequest(
                'Creating a note requires a string body.'
            );
        }
        $tags = $this->validateTags($data['tags'] ?? []);

        $this->backend->getShare($notepadId);
        $storage = $this->backend->driver($notepadId);
        try {
            $memoId = $storage->add(
                $storage->getMemoDescription($body),
                $body,
                $tags,
            );
            $memo = $storage->get($memoId);
        } catch (\Mnemo_Exception $e) {
            throw AdminResourceException::internalError(
                'Unable to create Mnemo note.',
                $e,
            );
        }

        return $this->represent($memo);
    }

    public function update(string $id, array $patch): array
    {
        $found = $this->findNote($id);
        $memo = $found['memo'];
        $storage = $found['storage'];
        $currentNotepadId = (string) $memo['memolist_id'];

        if (array_key_exists('body', $patch) || array_key_exists('tags', $patch)) {
            if (!is_string($memo['body'])) {
                throw AdminResourceException::invalidRequest(
                    'An encrypted note cannot be edited without its passphrase.'
                );
            }
            $body = array_key_exists('body', $patch)
                ? $patch['body']
                : $memo['body'];
            if (!is_string($body)) {
                throw AdminResourceException::invalidRequest(
                    'Note body must be a string.'
                );
            }
            $tags = array_key_exists('tags', $patch)
                ? $this->validateTags($patch['tags'])
                : $memo['tags'];
            try {
                $storage->modify(
                    $memo['memo_id'],
                    $storage->getMemoDescription($body),
                    $body,
                    $tags,
                );
            } catch (\Mnemo_Exception $e) {
                throw AdminResourceException::internalError(
                    "Unable to update Mnemo note: {$id}",
                    $e,
                );
            }
        }

        if (isset($patch['notepadId']) && $patch['notepadId'] !== $currentNotepadId) {
            if (!is_string($patch['notepadId']) || $patch['notepadId'] === '') {
                throw AdminResourceException::invalidRequest(
                    'Note notepadId must be a non-empty string.'
                );
            }
            $this->backend->getShare($patch['notepadId']);
            try {
                $storage->move($memo['memo_id'], $patch['notepadId']);
            } catch (\Mnemo_Exception $e) {
                throw AdminResourceException::internalError(
                    "Unable to move Mnemo note: {$id}",
                    $e,
                );
            }
        }

        return $this->get($id);
    }

    public function delete(string $id): void
    {
        $found = $this->findNote($id);
        try {
            $found['storage']->delete($found['memo']['memo_id']);
        } catch (\Mnemo_Exception $e) {
            throw AdminResourceException::internalError(
                "Unable to delete Mnemo note: {$id}",
                $e,
            );
        }
    }

    public function search(array $filter): array
    {
        $items = $this->listNotes();
        $items = array_values(array_filter(
            $items,
            static function (array $item) use ($filter): bool {
                foreach (['description', 'notepadId'] as $field) {
                    if (!isset($filter[$field]) || $filter[$field] === '') {
                        continue;
                    }
                    if (stripos((string) $item[$field], (string) $filter[$field]) === false) {
                        return false;
                    }
                }

                return true;
            },
        ));

        return ['items' => $items];
    }

    /**
     * @return list<array>
     */
    private function listNotes(?string $notepadId = null): array
    {
        $items = [];
        foreach ($this->backend->listShares() as $share) {
            $id = (string) $share->getName();
            if ($notepadId !== null && $id !== $notepadId) {
                continue;
            }

            $storage = $this->backend->driver($id);
            try {
                $storage->retrieve();
            } catch (\Mnemo_Exception $e) {
                throw AdminResourceException::internalError(
                    "Unable to list notes in notepad: {$id}",
                    $e,
                );
            }
            foreach ($storage->listMemos() as $memo) {
                $items[] = $this->represent($memo);
            }
        }

        return $items;
    }

    /**
     * @return array{memo: array, storage: \Mnemo_Driver}
     */
    private function findNote(string $id): array
    {
        foreach ($this->backend->listShares() as $share) {
            $notepadId = (string) $share->getName();
            $storage = $this->backend->driver($notepadId);
            try {
                $storage->retrieve();
            } catch (\Mnemo_Exception $e) {
                throw AdminResourceException::internalError(
                    "Unable to retrieve notes in notepad: {$notepadId}",
                    $e,
                );
            }
            foreach ($storage->listMemos() as $memo) {
                if (($memo['uid'] ?? null) === $id) {
                    return ['memo' => $memo, 'storage' => $storage];
                }
            }
        }

        throw AdminResourceException::notFound("Note not found: {$id}");
    }

    private function represent(array $memo): array
    {
        $body = $memo['body'] ?? null;
        if (!is_string($body)) {
            $body = null;
        }

        return [
            'id' => (string) $memo['uid'],
            'notepadId' => (string) $memo['memolist_id'],
            'description' => (string) ($memo['desc'] ?? ''),
            'body' => $body,
            'tags' => array_values($memo['tags'] ?? []),
            'encrypted' => (bool) ($memo['encrypted'] ?? false),
        ];
    }

    private function validateTags(mixed $tags): array
    {
        if (!is_array($tags)) {
            throw AdminResourceException::invalidRequest(
                'Note tags must be an array of strings.'
            );
        }
        foreach ($tags as $tag) {
            if (!is_string($tag)) {
                throw AdminResourceException::invalidRequest(
                    'Note tags must be an array of strings.'
                );
            }
        }

        return array_values($tags);
    }
}
