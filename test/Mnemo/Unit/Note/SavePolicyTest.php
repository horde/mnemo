<?php

declare(strict_types=1);

/**
 * Copyright 2026 The Horde Project (http://www.horde.org/)
 *
 * See the enclosed file LICENSE for license information (ASL). If you
 * did not receive this file, see http://www.horde.org/licenses/apache.
 *
 * @author     Torben Dannhauer <torben@dannhauer.de>
 * @category   Horde
 * @copyright  2026 The Horde Project
 * @license    http://www.horde.org/licenses/apache ASL
 * @package    Mnemo
 * @subpackage UnitTests
 */

use Horde\Mnemo\Note\SavePolicy;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../Stub/Share.php';

/**
 * Regression tests for the save_memo authorization.
 *
 * Notepad "victim" belongs to alice. Notepad "attacker" belongs to bob.
 * bob posts save_memo with memolist_original=victim and
 * notepad_target=attacker; the note in the victim notepad must stay
 * untouched unless bob may edit it.
 *
 * @covers \Horde\Mnemo\Note\SavePolicy
 */
class Mnemo_Unit_Note_SavePolicyTest extends TestCase
{
    private const ALL = Horde_Perms::SHOW | Horde_Perms::READ
        | Horde_Perms::EDIT | Horde_Perms::DELETE;

    private SavePolicy $policy;

    public function setUp(): void
    {
        $this->policy = new SavePolicy();
    }

    private function share(string $name, array $perms): Mnemo_Stub_Share
    {
        return new Mnemo_Stub_Share($name, $perms);
    }

    public function testNewNoteNeedsEditOnTarget(): void
    {
        $own = $this->share('attacker', ['bob' => self::ALL]);
        $foreign = $this->share('victim', ['alice' => self::ALL]);

        $this->assertSame(
            SavePolicy::ALLOWED,
            $this->policy->check('bob', $own, null)
        );
        $this->assertSame(
            SavePolicy::DENIED_TARGET,
            $this->policy->check('bob', $foreign, null)
        );
    }

    public function testOwnerMaySaveOwnNote(): void
    {
        $own = $this->share('attacker', ['bob' => self::ALL]);

        $this->assertSame(
            SavePolicy::ALLOWED,
            $this->policy->check('bob', $own, $own)
        );
    }

    public function testEditorMaySaveSharedNote(): void
    {
        $shared = $this->share('victim', [
            'alice' => self::ALL,
            'bob' => Horde_Perms::SHOW | Horde_Perms::READ | Horde_Perms::EDIT,
        ]);

        $this->assertSame(
            SavePolicy::ALLOWED,
            $this->policy->check('bob', $shared, $shared)
        );
    }

    /**
     * Original notepad shared read-only: saving into an own notepad must
     * not overwrite the note in the original notepad.
     */
    public function testReadOnlyOriginalIsDenied(): void
    {
        $own = $this->share('attacker', ['bob' => self::ALL]);
        $victim = $this->share('victim', [
            'alice' => self::ALL,
            'bob' => Horde_Perms::SHOW | Horde_Perms::READ,
        ]);

        $this->assertSame(
            SavePolicy::DENIED_ORIGINAL,
            $this->policy->check('bob', $own, $victim)
        );
    }

    /**
     * Original notepad not shared at all.
     */
    public function testUnsharedOriginalIsDenied(): void
    {
        $own = $this->share('attacker', ['bob' => self::ALL]);
        $victim = $this->share('victim', ['alice' => self::ALL]);

        $this->assertSame(
            SavePolicy::DENIED_ORIGINAL,
            $this->policy->check('bob', $own, $victim)
        );
    }

    /**
     * Target denied takes precedence; the original notepad is irrelevant
     * when the user may not write to the target.
     */
    public function testForeignTargetIsDeniedEvenForOwnNote(): void
    {
        $own = $this->share('attacker', ['bob' => self::ALL]);
        $victim = $this->share('victim', ['alice' => self::ALL]);

        $this->assertSame(
            SavePolicy::DENIED_TARGET,
            $this->policy->check('bob', $victim, $own)
        );
    }

    /**
     * EDIT without DELETE on the original notepad allows saving in place
     * but not moving the note away.
     */
    public function testMoveNeedsDeleteOnOriginal(): void
    {
        $own = $this->share('attacker', ['bob' => self::ALL]);
        $shared = $this->share('victim', [
            'alice' => self::ALL,
            'bob' => Horde_Perms::SHOW | Horde_Perms::READ | Horde_Perms::EDIT,
        ]);

        $this->assertSame(
            SavePolicy::ALLOWED,
            $this->policy->check('bob', $shared, $shared)
        );
        $this->assertSame(
            SavePolicy::DENIED_MOVE,
            $this->policy->check('bob', $own, $shared)
        );
    }

    public function testMoveAllowedWithDeleteOnOriginal(): void
    {
        $own = $this->share('attacker', ['bob' => self::ALL]);
        $shared = $this->share('victim', [
            'alice' => self::ALL,
            'bob' => self::ALL,
        ]);

        $this->assertSame(
            SavePolicy::ALLOWED,
            $this->policy->check('bob', $own, $shared)
        );
    }
}
