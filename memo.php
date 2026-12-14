<?php

use Horde\Mnemo\Note\SavePolicy;
use Horde\Util\Util;

/**
 * Copyright 2001-2026 Horde LLC (http://www.horde.org/)
 *
 * See the enclosed file LICENSE for license information (ASL). If you
 * did not receive this file, see http://www.horde.org/licenses/apache.
 *
 * @package Mnemo
 * @author  Chuck Hagenbuch <chuck@horde.org>
 * @author  Jan Schneider <jan@horde.org>
 */

/**
 * Encryption tests.
 */
function showPassphrase($memo)
{
    global $notification;

    if (!($memo['body'] instanceof Mnemo_Exception)) {
        return false;
    }

    /* Check for secure connection. */
    $secure_check = Horde::isConnectionSecure();

    if ($memo['body']->getCode() == Mnemo::ERR_NO_PASSPHRASE) {
        if ($secure_check) {
            $notification->push(_("This note has been encrypted, please provide the password."), 'horde.message');
            return true;
        }
        $notification->push(_("This note has been encrypted, and cannot be decrypted without a secure web connection"), 'horde.error');
        $memo['body'] = '';
        return false;
    }

    if ($memo['body']->getCode() == Mnemo::ERR_DECRYPT) {
        if ($secure_check) {
            $notification->push(_("This note cannot be decrypted:") . ' ' . $memo['body']->getMessage(), 'horde.message');
            return true;
        }
        $notification->push(_("This note has been encrypted, and cannot be decrypted without a secure web connection"), 'horde.error');
        $memo['body'] = '';
        return false;
    }

    $notification->push($memo['body'], 'horde.error');
    $memo['body'] = '';

    return false;
}

function getShare($notepad)
{
    global $mnemo_shares, $notification;

    try {
        return $mnemo_shares->getShare($notepad);
    } catch (Horde_Share_Exception $e) {
        $notification->push(sprintf(_("There was an error viewing this notepad: %s"), $e->getMessage()), 'horde.error');
        Horde::url('list.php', true)->redirect();
    }
}

require_once __DIR__ . '/lib/Application.php';
Horde_Registry::appInit('mnemo');
$user = $registry->getAuth();

/* Redirect to the notepad view if no action has been requested. */
$memo_id = Util::getFormData('memo');
$memolist_id = Util::getFormData('memolist');
$actionID = Util::getFormData('actionID');
if (is_null($actionID)) {
    Horde::url('list.php', true)->redirect();
}

/* Editor state. save_memo reaches this view without setting these. */
$show_passphrase = false;
$memo_encrypted = false;
$title = _("New Note");

/* Run through the action handlers. */
switch ($actionID) {
    case 'add_memo':
        /* Check permissions. */
        if ($injector->getInstance('Horde_Core_Perms')->hasAppPermission('max_notes') !== true
            && $injector->getInstance('Horde_Core_Perms')->hasAppPermission('max_notes') <= Mnemo::countMemos()) {
            Horde::permissionDeniedError(
                'mnemo',
                'max_notes',
                sprintf(_("You are not allowed to create more than %d notes."), $injector->getInstance('Horde_Core_Perms')->hasAppPermission('max_notes'))
            );
            Horde::url('list.php', true)->redirect();
        }

        /* Set up the note attributes. */
        if (empty($memolist_id)) {
            try {
                $memolist_id = Mnemo::getDefaultNotepad();
            } catch (Mnemo_Exception $e) {
                $notification->push($e);
                Horde::url('list.php', true)->redirect();
            }
        }
        if (!getShare($memolist_id)->hasPermission($user, Horde_Perms::EDIT)) {
            $notification->push(_("Access denied addings notes to this notepad."), 'horde.error');
            Horde::url('list.php', true)->redirect();
        }
        $memo_id = null;
        $memo_body = '';
        $memo_encrypted = $show_passphrase = false;
        $storage = $injector->getInstance('Mnemo_Factory_Driver')->create();
        $memo_tags = [];

        $title = _("New Note");
        break;

    case 'modify_memo':
        if (!getShare($memolist_id)->hasPermission($user, Horde_Perms::EDIT)) {
            $notification->push(_("Access denied editing note."), 'horde.error');
            Horde::url('list.php', true)->redirect();
        }

        /* Check if a passphrase has been sent. */
        $passphrase = Util::getFormData('memo_passphrase');

        /* Get the current note. */
        try {
            $memo = Mnemo::getMemo($memolist_id, $memo_id, $passphrase);
        } catch (Horde_Exception_NotFound $e) {
            $notification->push(_("Note not found."), 'horde.error');
            Horde::url('list.php', true)->redirect();
        }
        $storage = $injector->getInstance('Mnemo_Factory_Driver')
            ->create($memolist_id);

        /* Encryption tests. */
        $show_passphrase = showPassphrase($memo);

        /* Set up the note attributes. */
        $memo_body = $memo['body'];
        $memo_encrypted = $memo['encrypted'];
        $memo_tags = $memo['tags'];
        $title = sprintf(_("Edit: %s"), $memo['desc']);
        break;

    case 'save_memo':
        /* Get the form values. */
        $memo_id = Util::getFormData('memo');
        $memo_body = Util::getFormData('memo_body');
        $memo_tags = Util::getFormData('memo_tags');
        $memolist_original = Util::getFormData('memolist_original');
        $notepad_target = Util::getFormData('notepad_target');
        $memo_passphrase = Util::getFormData('memo_passphrase');
        $memo_passphrase2 = Util::getFormData('memo_passphrase2');

        // Save the memolist in case saving fails Bug: 12855
        $memolist_id = $notepad_target;

        /* Both notepad IDs come from the request. An existing note is
         * read from and written to $memolist_original, so that notepad
         * needs the same EDIT permission as the target; a move
         * additionally needs DELETE on the original notepad. */
        $saveCheck = (new SavePolicy())->check(
            $user,
            getShare($notepad_target),
            empty($memo_id) ? null : getShare($memolist_original)
        );
        switch ($saveCheck) {
            case SavePolicy::DENIED_TARGET:
                $notification->push(
                    _("Access denied saving note to this notepad."),
                    'horde.error'
                );
                Horde::url('list.php', true)->redirect();
                break;

            case SavePolicy::DENIED_ORIGINAL:
                $notification->push(_("Access denied editing note."), 'horde.error');
                Horde::url('list.php', true)->redirect();
                break;

            case SavePolicy::DENIED_MOVE:
                /* The user may edit the note but not remove it from its
                 * notepad: keep it where it is and save it there. */
                $notification->push(_("Access denied moving the note."), 'horde.error');
                $memolist_id = $notepad_target = $memolist_original;
                break;
        }

        if ($memo_passphrase != $memo_passphrase2) {
            $notification->push(_("The passwords don't match."), 'horde.error');
            if (empty($memo_id)) {
                $title = _("New Note");
            } else {
                $actionID = 'modify_memo';
                $memo = Mnemo::getMemo($memolist_original, $memo_id);
                if (!$memo || !isset($memo['memo_id'])) {
                    $notification->push(_("Note not found."), 'horde.error');
                    Horde::url('list.php', true)->redirect();
                }
                $title = sprintf(_("Edit: %s"), $memo['desc']);
                $show_passphrase = showPassphrase($memo);
                $memo_encrypted = $memo['encrypted'];
                $memolist_id = $memolist_original;
            }
            $storage = $injector->getInstance('Mnemo_Factory_Driver')
                ->create($memolist_original);
            break;
        } else {
            /* If $memo_id is set, we're modifying an existing note.  Otherwise,
             * we're adding a new note with the provided attributes. */
            if (!empty($memo_id)) {
                $storage = $injector->getInstance('Mnemo_Factory_Driver')
                    ->create($memolist_original);
                if ($memolist_original != $notepad_target) {
                    /* Moving the note to another notepad. DELETE on the
                     * original notepad was checked by SavePolicy above. */
                    $storage->move($memo_id, $notepad_target);
                    $storage = $injector->getInstance('Mnemo_Factory_Driver')
                        ->create($notepad_target);
                }
                $memo_desc = $storage->getMemoDescription($memo_body);
                if (!strlen($memo_passphrase)
                    && Util::getFormData('memo_encrypt') == 'on') {
                    $memo_passphrase = Mnemo::getPassphrase($memo_id);
                }
                try {
                    $storage->modify(
                        $memo_id,
                        $memo_desc,
                        $memo_body,
                        $memo_tags,
                        $memo_passphrase
                    );
                } catch (Mnemo_Exception $e) {
                    $haveError = $e->getMessage();
                }
            } else {
                /* Check permissions. */
                if ($injector->getInstance('Horde_Core_Perms')->hasAppPermission('max_notes') !== true
                    && $injector->getInstance('Horde_Core_Perms')->hasAppPermission('max_notes') <= Mnemo::countMemos()) {
                    Horde::url('list.php', true)->redirect();
                }
                /* Creating a new note. */
                $storage = $injector->getInstance('Mnemo_Factory_Driver')
                    ->create($notepad_target);
                $memo_desc = $storage->getMemoDescription($memo_body);
                try {
                    $memo_id = $storage->add(
                        $memo_desc,
                        $memo_body,
                        $memo_tags,
                        $memo_passphrase
                    );
                } catch (Mnemo_Exception $e) {
                    $haveError = $e->getMessage();
                }
            }

            /* Check our results. */
            if (!empty($haveError)) {
                $notification->push(sprintf(_("There was an error saving the note: %s"), $haveError), 'horde.warning');
            } else {
                $notification->push(sprintf(_("Successfully saved \"%s\"."), $memo_desc), 'horde.success');
            }
        }

        /* Return to the notepad view, or stay on the editor after Save.
         * Keep the submitted body: reloading an encrypted note would replace
         * it with a passphrase prompt. */
        if (!Util::getFormData('save_only')) {
            Horde::url('list.php', true)->redirect();
        }
        $show_passphrase = false;
        $memo_encrypted = strlen((string) $memo_passphrase) > 0
            || Util::getFormData('memo_encrypt') == 'on';
        if (!empty($memo_id)) {
            $actionID = 'modify_memo';
            $title = sprintf(_("Edit: %s"), $memo_desc);
        }
        break;

    case 'delete_memos':
        /* Delete the note if we're provided with a valid note ID. Check
         * the permission before touching the note so that the response
         * does not reveal whether a note exists in a foreign notepad. */
        if (!is_null($memo_id)) {
            if (getShare($memolist_id)->hasPermission($user, Horde_Perms::DELETE)) {
                $storage = $injector->getInstance('Mnemo_Factory_Driver')
                    ->create($memolist_id);
                try {
                    $storage->delete($memo_id);
                    $notification->push(_("The note was deleted."), 'horde.success');
                } catch (Horde_Exception_NotFound $e) {
                    $notification->push(_("Note not found."), 'horde.error');
                } catch (Mnemo_Exception $e) {
                    $notification->push(sprintf(_("There was an error removing the note: %s"), $e->getMessage()), 'horde.warning');
                }
            } else {
                $notification->push(_("Access denied deleting note."), 'horde.warning');
            }
        }

        /* Return to the notepad. */
        Horde::url('list.php', true)->redirect();
        // no break
    default:
        Horde::url('list.php', true)->redirect();
}

$view = $injector->createInstance('Horde_View');
$view->formInput = Util::formInput();
$view->id = $memo_id;
$view->listid = $memolist_id;
$view->modify = $actionID == 'modify_memo';
$view->passphrase = $show_passphrase;
$view->title = $title;
$view->url = Horde::url('memo.php');

if (!$view->modify || !$view->passphrase) {
    $injector->getInstance('Horde_Core_Factory_Imple')
        ->create('Mnemo_Ajax_Imple_TagAutoCompleter', ['id' => 'memo_tags']);
    $view->body = $memo_body;
    $view->count = sprintf(
        _("%s characters"),
        '<span id="mnemo-count">'
            . Horde_String::length(str_replace(["\r", "\n"], '', $memo_body))
            . '</span>'
    );
    $view->encrypted = $memo_encrypted;
    $view->encryption = $storage->encryptionSupported();
    try {
        /**
         * ARCHITECTURE VIOLATION: Using deprecated Horde::callHook()
         * @deprecated Use $GLOBALS['injector']->getInstance('Horde_Core_Hooks')->callHook() instead
         * @see Horde_Deprecated::callHook()
         */
        $view->help = Horde::callHook('description_help', [], 'mnemo', '');
    } catch (Horde_Exception_HookNotSet $e) {
    }
    /**
     * ARCHITECTURE VIOLATION: Using deprecated Horde::img()
     * @deprecated Use Horde_Themes_Image::tag() instead
     * @see Horde_Deprecated::img()
     */
    $view->loadingImg = Horde::img('loading.gif', _("Loading..."));
    $view->notepads = [];
    if (!$prefs->isLocked('default_notepad')) {
        foreach (Mnemo::listNotepads(false, Horde_Perms::SHOW) as $id => $notepad) {
            if (!$notepad->hasPermission($user, Horde_Perms::EDIT)) {
                continue;
            }
            $view->notepads[] = [
                'id' => $id,
                'selected' => $id == $memolist_id,
                'label' => Mnemo::getLabel($notepad),
            ];
        }
    }
    $view->tags = is_array($memo_tags) ? implode(', ', $memo_tags) : $memo_tags;
    if ($memo_id
        && $mnemo_shares->getShare($memolist_id)->hasPermission($user, Horde_Perms::DELETE)) {
        $view->delete = Horde::url('memo.php')->add([
            'memo' => $memo_id,
            'memolist' => $memolist_id,
            'actionID' => 'delete_memos',
        ]);
    }
}

$page_output->addScriptFile('memo.js');
$page_output->header([
    'title' => $title,
]);
$notification->notify();
echo $view->render('memo/memo');
$page_output->footer();
