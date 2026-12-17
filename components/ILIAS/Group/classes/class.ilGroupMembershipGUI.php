<?php

/**
 * This file is part of ILIAS, a powerful learning management system
 * published by ILIAS open source e-Learning e.V.
 *
 * ILIAS is licensed with the GPL-3.0,
 * see https://www.gnu.org/licenses/gpl-3.0.en.html
 * You should have received a copy of said license along with the
 * source code, too.
 *
 * If this is not the case or you just want to try ILIAS, you'll find
 * us at:
 * https://www.ilias.de
 * https://github.com/ILIAS-eLearning
 *
 *********************************************************************/

declare(strict_types=1);
use ILIAS\HTTP\GlobalHttpState;
use ILIAS\Refinery\Factory;

/**
 * GUI class for membership features
 *
 * @author Stefan Meyer <smeyer.ilias@gmx.de>
 *
 * @ilCtrl_Calls ilGroupMembershipGUI: ilMailMemberSearchGUI, ilUsersGalleryGUI, ilRepositorySearchGUI
 * @ilCtrl_Calls ilGroupMembershipGUI: ilCourseParticipantsGroupsGUI, ilObjectCustomuserFieldsGUI
 * @ilCtrl_Calls ilGroupMembershipGUI: ilSessionOverviewGUI
 * @ilCtrl_Calls ilGroupMembershipGUI: ilMemberExportGUI
 *
 */
class ilGroupMembershipGUI extends ilMembershipGUI
{
    protected GlobalHttpState $http;
    protected Factory $refinery;
    // fau: uiHooksCourseGroup - cache member row warning providers
    private ?array $member_row_warning_hooks = null;
    // fau.

    public function __construct(ilObjectGUI $repository_gui, ilObject $repository_obj)
    {
        global $DIC;

        parent::__construct($repository_gui, $repository_obj);
        $this->refinery = $DIC->refinery();
        $this->http = $DIC->http();
    }

    // fau: uiHooksCourseGroup - allow plugins to handle group membership commands
    public function executeCommand(): void
    {
        foreach ($this->getGroupMembershipUIHookGUIs() as $hook_gui) {
            if (
                method_exists($hook_gui, 'handleGroupMembershipCommand') &&
                $hook_gui->handleGroupMembershipCommand($this)
            ) {
                return;
            }
        }

        parent::executeCommand();
    }

    protected function showParticipantsToolbar(): void
    {
        parent::showParticipantsToolbar();

        foreach ($this->getGroupMembershipUIHookGUIs() as $hook_gui) {
            if (method_exists($hook_gui, 'getGroupMembershipToolbarButtons')) {
                foreach ($hook_gui->getGroupMembershipToolbarButtons($this) as $button) {
                    $this->toolbar->addButton($button['title'], $button['command']);
                }
            }
        }
    }

    // fau: uiHooksCourseGroup - allow plugins to add group membership commands
    /**
     * @return array<int, array{title: string, command: string}>
     */
    public function getGroupMembershipMultiCommands(): array
    {
        $commands = [];
        foreach ($this->getGroupMembershipUIHookGUIs() as $hook_gui) {
            if (method_exists($hook_gui, 'getGroupMembershipMultiCommands')) {
                $commands = array_merge($commands, $hook_gui->getGroupMembershipMultiCommands($this));
            }
        }
        return $commands;
    }

    // fau: uiHooksCourseGroup - allow plugins to provide member row warnings
    /**
     * @return string[] Plain-text warnings for a member row.
     */
    public function getGroupMembershipRowWarnings(int $user_id): array
    {
        $this->member_row_warning_hooks ??= $this->getGroupMembershipUIHookGUIs();
        $warnings = [];
        foreach ($this->member_row_warning_hooks as $hook_gui) {
            if (method_exists($hook_gui, 'getGroupMembershipRowWarnings')) {
                $warnings = array_merge($warnings, $hook_gui->getGroupMembershipRowWarnings($this, $user_id));
            }
        }
        return $warnings;
    }
    // fau.

    /**
     * @return ilUIHookPluginGUI[]
     */
    protected function getGroupMembershipUIHookGUIs(): array
    {
        global $DIC;

        $hooks = [];
        $errorMessage = null;
        foreach ($DIC['component.factory']->getActivePluginsInSlot('uihk') as $plugin) {
            $hook_gui = $plugin->getUIClassInstance();
            if (!in_array($plugin->getId(), ['cwla', 'etstat'])) {
                $errorMessage .= "The plugin " . $plugin->getId() . " is potenially not compatible with StudOn. Please contact the StudOn team.<br>";
            }
            if ($hook_gui instanceof ilUIHookPluginGUI) {
                $hooks[] = $hook_gui;
            }
        }
        
        if ($errorMessage) {
            $this->tpl->setOnScreenMessage('failure', $errorMessage, true);
        }
        return $hooks;
    }
    // fau.

    /**
     * @return ilAbstractMailMemberRoles | null
     */
    protected function getMailMemberRoles(): ?ilAbstractMailMemberRoles
    {
        return new ilMailMemberGroupRoles();
    }


    /**
     * Filter user ids by access
     * @param int[] $a_user_ids
     * @return int[]
     */
    public function filterUserIdsByRbacOrPositionOfCurrentUser(array $a_user_ids): array
    {
        return $this->access->filterUserIdsByRbacOrPositionOfCurrentUser(
            'manage_members',
            'manage_members',
            $this->getParentObject()->getRefId(),
            $a_user_ids
        );
    }

    public function assignMembers(array $user_ids, string $a_type): bool
    {
        $a_type = (int) $a_type;

        $user_ids = array_diff($user_ids, [ANONYMOUS_USER_ID]);
        if (!count($user_ids)) {
            $this->lng->loadLanguageModule('search');
            $this->tpl->setOnScreenMessage('failure', $this->lng->txt('search_err_user_not_exist'), true);
            return false;
        }

        $assigned = false;
        foreach ($user_ids as $new_member) {
            $new_member = (int) $new_member;
            if ($this->getMembersObject()->isAssigned($new_member)) {
                continue;
            }
            switch ($a_type) {
                case $this->getParentObject()->getDefaultAdminRole():
                    $this->getMembersObject()->add($new_member, ilParticipants::IL_GRP_ADMIN);
                    $this->getMembersObject()->sendNotification(
                        ilGroupMembershipMailNotification::TYPE_ADMISSION_MEMBER,
                        $new_member
                    );
                    $assigned = true;
                    break;

                case $this->getParentObject()->getDefaultMemberRole():
                    $this->getMembersObject()->add($new_member, ilParticipants::IL_GRP_MEMBER);
                    $this->getMembersObject()->sendNotification(
                        ilGroupMembershipMailNotification::TYPE_ADMISSION_MEMBER,
                        $new_member
                    );
                    $assigned = true;
                    break;

                default:
                    if (in_array($a_type, $this->getParentObject()->getLocalGroupRoles(true))) {
                        $this->getMembersObject()->add($new_member, ilParticipants::IL_GRP_MEMBER);
                        $this->getMembersObject()->updateRoleAssignments($new_member, (array) $a_type);
                    } else {
                        ilLoggerFactory::getLogger('crs')->notice('Can not find role with id .' . $a_type . ' to assign users.');
                        $this->tpl->setOnScreenMessage('failure', $this->lng->txt("crs_cannot_find_role"), true);
                        return false;
                    }
                    $this->getMembersObject()->sendNotification(
                        ilGroupMembershipMailNotification::TYPE_ADMISSION_MEMBER,
                        $new_member
                    );
                    $assigned = true;
                    break;
            }
        }

        if ($assigned) {
            $this->tpl->setOnScreenMessage('success', $this->lng->txt("grp_msg_member_assigned"), true);
        } else {
            $this->tpl->setOnScreenMessage('info', $this->lng->txt('grp_users_already_assigned'), true);
        }
        $this->ctrl->redirect($this, 'participants');
        return true;
    }

    /**
     * save in participants table
     */
    protected function updateParticipantsStatus(): void
    {
        // fau: setPassedFlag - get the posted values
        $passed = isset($_POST['passed']) ? (array) $_POST['passed'] : [];
        // fau.

        $participants = [];
        if ($this->http->wrapper()->post()->has('visible_member_ids')) {
            $participants = $this->http->wrapper()->post()->retrieve(
                'visible_member_ids',
                $this->refinery->kindlyTo()->listOf(
                    $this->refinery->kindlyTo()->int()
                )
            );
        }
        $notification = [];
        if ($this->http->wrapper()->post()->has('notification')) {
            $notification = $this->http->wrapper()->post()->retrieve(
                'notification',
                $this->refinery->kindlyTo()->listOf(
                    $this->refinery->kindlyTo()->int()
                )
            );
        }
        $contact = [];
        if ($this->http->wrapper()->post()->has('contact')) {
            $contact = $this->http->wrapper()->post()->retrieve(
                'contact',
                $this->refinery->kindlyTo()->listOf(
                    $this->refinery->kindlyTo()->int()
                )
            );
        }
        foreach ($participants as $mem_id) {
            // fau: setPassedFlag - update the lp status when members are saved
            if ($this->getParentObject()->isManualLPStatusSettingAllowed()) {
                $this->getParentObject()->setLPStatusManually($mem_id, in_array($mem_id, $passed));
            }
            // fau.            
            if ($this->getMembersObject()->isAdmin($mem_id)) {
                $this->getMembersObject()->updateContact($mem_id, in_array($mem_id, $contact));
                $this->getMembersObject()->updateNotification($mem_id, in_array($mem_id, $notification));
            } else {
                $this->getMembersObject()->updateContact($mem_id, false);
                $this->getMembersObject()->updateNotification($mem_id, false);
            }
        }
        $this->tpl->setOnScreenMessage('success', $this->lng->txt('settings_saved'), true);
        $this->ctrl->redirect($this, 'participants');
    }


    protected function initParticipantTableGUI(): ilGroupParticipantsTableGUI
    {
        $show_tracking =
            (ilObjUserTracking::_enabledLearningProgress() && ilObjUserTracking::_enabledUserRelatedData())
        ;
        if ($show_tracking) {
            $olp = ilObjectLP::getInstance($this->getParentObject()->getId());
            $show_tracking = $olp->isActive();
        }

        return new ilGroupParticipantsTableGUI(
            $this,
            $this->getParentObject(),
            $show_tracking
        );
    }

    protected function initEditParticipantTableGUI(array $participants): ilGroupEditParticipantsTableGUI
    {
        $table = new ilGroupEditParticipantsTableGUI($this, $this->getParentObject());
        $table->setTitle($this->lng->txt($this->getParentObject()->getType() . '_header_edit_members'));
        $table->setData($this->getParentGUI()->readMemberData($participants));

        return $table;
    }



    /**
     * Init participant view template
     */
    protected function initParticipantTemplate(): void
    {
        $this->tpl->addBlockFile('ADM_CONTENT', 'adm_content', 'tpl.grp_edit_members.html', 'components/ILIAS/Group');
    }

    public function getLocalTypeRole(bool $a_translation = false): array
    {
        return $this->getParentObject()->getLocalGroupRoles($a_translation);
    }


    protected function initWaitingList(): ilGroupWaitingList
    {
        return new ilGroupWaitingList($this->getParentObject()->getId());
    }

    /**
     * @inheritDoc
     */
    protected function getDefaultRole(): ?int
    {
        return $this->getParentGUI()->getObject()->getDefaultMemberRole();
    }

    public function getPrintMemberData(array $a_members): array
    {
        $member_data = $this->readMemberData($a_members, array());
        $member_data = $this->getParentGUI()->addCustomData($member_data);
        return $member_data;
    }

    /**
     * Callback from attendance list
     */
    public function getAttendanceListUserData(int $user_id, array $filters = []): array
    {
        if (is_array($this->member_data) && array_key_exists($user_id, $this->member_data)) {
            $user_data = $this->member_data[$user_id];
            if (isset($user_data['access_time_unix'])) {
                ilDatePresentation::setUseRelativeDates(false);
                $user_data['access'] = ilDatePresentation::formatDate(
                    new ilDateTime($user_data['access_time_unix'], IL_CAL_UNIX)
                );
                ilDatePresentation::setUseRelativeDates(true);
            }
            if (isset($this->member_data['progress'])) {
                $user_data['progress'] = $this->lng->txt($this->member_data['progress']);
            }
            return $user_data;
        }
        return [];
    }

    /**
     * @inheritDoc
     */
    protected function getMailContextOptions(): array
    {
        $context_options = [
            ilMail::PROP_CONTEXT_SUBJECT_PREFIX => ilContainer::_lookupContainerSetting(
                $this->getParentObject()->getId(),
                ilObjectServiceSettingsGUI::EXTERNAL_MAIL_PREFIX,
                ''
            ),
        ];

        return $context_options;
    }

    // fau: setPassedFlag - new command bulkSetPassedFlag()
    protected function bulkSetPassedFlag()
    {
        $_POST['participants'] = $_POST['participants'] ?? [];
        $_POST['visible_member_ids'] = $_POST['visible_member_ids'] ?? [];
        $participants = (array) $_POST['participants'];
        $visible_members = (array) $_POST['visible_member_ids'];

        if (!$this->getParentObject()->isManualLPStatusSettingAllowed()) {
            $this->tpl->setOnScreenMessage('failure', $this->lng->txt("no_permission"), true);
            $this->ctrl->redirect($this, 'participants');
        }
        if (!is_array($participants) or !count($participants)) {
            $this->tpl->setOnScreenMessage('failure', $this->lng->txt("no_checkbox"), true);
            $this->ctrl->redirect($this, 'participants');
        }
        foreach ($participants as $participant) {
            if ($this->getMembersObject()->isAssigned((int) $participant)) {
                $this->getParentObject()->setLPStatusManually($participant, in_array($participant, $visible_members));
            }
        }

        $this->tpl->setOnScreenMessage('success', $this->lng->txt('grp_selected_members_set_to_passed'), true);
        $this->ctrl->redirect($this, "participants");

        return true;
    }
    // fau.

}
