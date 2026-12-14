<?php

declare(strict_types=1);

/**
 * Copyright 2026 The Horde Project (http://www.horde.org/)
 *
 * See the enclosed file LICENSE for license information (ASL). If you
 * did not receive this file, see http://www.horde.org/licenses/apache.
 *
 * @author    Torben Dannhauer <torben@dannhauer.de>
 * @category  Horde
 * @copyright 2026 The Horde Project
 * @license   http://www.horde.org/licenses/apache ASL
 * @package   Mnemo
 */

namespace Horde\Mnemo\Note;

use Horde_Perms;
use Horde_Share_Object;

/**
 * Decides whether a user may save a note submitted from the note editor.
 *
 * The save_memo action receives two notepad IDs from the request: the
 * notepad that currently holds the note (memolist_original) and the
 * notepad the note should end up in (notepad_target). Both are chosen by
 * the client, so both have to be authorized against the user's share
 * permissions:
 *
 * - EDIT on the target notepad, always.
 * - EDIT on the original notepad when an existing note is saved. This is
 *   the same permission the editor itself requires (modify_memo).
 * - DELETE on the original notepad when the note is moved to a different
 *   notepad, because the move removes it from the original notepad. The
 *   caller may fall back to saving the note in place when only this check
 *   fails, since EDIT on the original notepad has been verified by then.
 *
 * Checking only the target notepad allowed a user with EDIT on any notepad
 * of their own to overwrite notes in notepads they could not edit
 * (CWE-863).
 */
final class SavePolicy
{
    /** The user may save the note. */
    public const ALLOWED = 'allowed';

    /** No EDIT permission on the notepad the note should be saved to. */
    public const DENIED_TARGET = 'target';

    /** No EDIT permission on the notepad that currently holds the note. */
    public const DENIED_ORIGINAL = 'original';

    /** No DELETE permission on the original notepad for a move. */
    public const DENIED_MOVE = 'move';

    /**
     * Checks the permissions needed to save a note.
     *
     * @param string $user                     The authenticated user.
     * @param Horde_Share_Object $target       Share of the notepad the note
     *                                         is saved to.
     * @param Horde_Share_Object|null $original Share of the notepad that
     *                                         currently holds the note, or
     *                                         null when a new note is
     *                                         created.
     *
     * @return string  One of the ALLOWED / DENIED_* constants.
     */
    public function check(
        string $user,
        Horde_Share_Object $target,
        ?Horde_Share_Object $original
    ): string {
        if (!$target->hasPermission($user, Horde_Perms::EDIT)) {
            return self::DENIED_TARGET;
        }

        if ($original === null) {
            return self::ALLOWED;
        }

        if (!$original->hasPermission($user, Horde_Perms::EDIT)) {
            return self::DENIED_ORIGINAL;
        }

        if ($original->getName() != $target->getName()
            && !$original->hasPermission($user, Horde_Perms::DELETE)) {
            return self::DENIED_MOVE;
        }

        return self::ALLOWED;
    }
}
