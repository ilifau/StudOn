<?php
// fau: regLog - test update-module event logging

/**
 * This file is part of ILIAS, a powerful learning management system
 * published by ILIAS open source e-Learning e.V.
 *
 * ILIAS is licensed under the GPL-3.0,
 * see https://www.gnu.org/licenses/gpl-3.0.en.html
 * You should have received a copy of the GPL-3.0 along with the
 * source code, too.
 *
 * If this is not the case or you just want to try ILIAS, you'll find
 * us at:
 * https://www.ilias.de
 * https://github.com/ILIAS-eLearning
 *
 *********************************************************************/

declare(strict_types=1);

use ILIAS\DI\Container;
use PHPUnit\Framework\TestCase;

class ilWaitingListModuleIdTest extends TestCase
{
    protected $backupGlobals = false;

    protected Container $dic;

    protected function setUp(): void
    {
        $this->dic = new Container();
        $GLOBALS['DIC'] = $this->dic;

        $db = $this->createMock(ilDBInterface::class);
        $db->method('quote')->willReturn('1');
        $db->method('manipulate')->willReturn(1);
        $this->setGlobalVariable('ilDB', $db);
        $this->setGlobalVariable('ilAppEventHandler', $this->createMock(ilAppEventHandler::class));

        parent::setUp();
    }

    public function testUpdateModuleIdCanSkipUpdateEvent(): void
    {
        $waiting_list = new class (0) extends ilWaitingList {
            public array $update_events = [];

            protected function raiseUpdateEvent($a_usr_id)
            {
                $this->update_events[] = $a_usr_id;
            }
        };

        $waiting_list->updateModuleId(10, 20, false);
        $waiting_list->updateModuleId(11, 21);

        $this->assertSame([11], $waiting_list->update_events);
    }

    protected function setGlobalVariable(string $name, $value): void
    {
        global $DIC;

        $GLOBALS[$name] = $value;
        unset($DIC[$name]);
        $DIC[$name] = static function (Container $c) use ($value) {
            return $value;
        };
    }
}
// fau.
