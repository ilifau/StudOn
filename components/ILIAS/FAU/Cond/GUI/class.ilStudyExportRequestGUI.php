<?php
/* fau: extendedAccess - new class ilStudyExportRequestGUI. */

/**
* Class lStudyExportRequestGUI
*
* @ilCtrl_Calls ilStudyExportRequestGUI:
*
*/
class ilStudyExportRequestGUI
{
    /** @var ilGlobalTemplate  */
    public $tpl;
    private ?string $form_action;

    public function __construct(?string $form_action = null)
    {
        global $DIC;

        $DIC->language()->loadLanguageModule('registration');

        $this->form_action = $form_action;
        $this->tpl = $DIC->ui()->mainTemplate();
        $this->tpl->setTitle("Antrag auf Teilnehmerdaten-Export");
    }


    public function executeCommand()
    {
        global $DIC;

        $cmd = $DIC->ctrl()->getCmd("showRequestForm");
        $this->$cmd();

        return true;
    }

    public function cancel()
    {
        ilUtil::redirect("index.php");
    }
    
    
    public function showRequestForm()
    {
        global $DIC;

        $ilUser = $DIC->user();
        $ilCtrl = $DIC->ctrl();
        $rbacsystem = $DIC->rbac()->system();

        $privacy = ilPrivacySettings::getInstance();

        $tpl = new ilTemplate("tpl.export_request.html", true, true, "components/ILIAS/FAU/Cond/GUI");

        if ($ilUser->getId() == ANONYMOUS_USER_ID) {
            $link = "login.php?target=" . $_GET["target"] . "&cmd=force_login&lang=" . $ilUser->getCurrentLanguage();
            ilUtil::redirect($link);
        } elseif ($rbacsystem->checkAccess('export_member_data', $privacy->getPrivacySettingsRefId())) {
            $tpl->touchBlock('hasright_message');
        } else {
            $tpl->setCurrentBlock('export_request');
            $tpl->setVariable("FORMACTION", $this->form_action ?? "goto.php?target=studon_exportrequest&cmd=post&cmdClass=ilstudyexportrequestgui");
            $tpl->setVariable("LOGIN", $ilUser->getLogin());
            ilDatePresentation::setUseRelativeDates(false);
            $tpl->setVariable("DATE", ilDatePresentation::formatDate(new ilDate(time(), IL_CAL_UNIX)));
            $tpl->setVariable("USERNAME", $ilUser->getFullname());
            $tpl->parseCurrentBlock();
        }

        $this->tpl->setContent($tpl->get());
        if ($this->form_action === null) {
            $this->tpl->printToStdout();
        }
    }


    public function submitRequest()
    {
        global $ilUser;

        $tpl = new ilTemplate("tpl.export_request.html", true, true, "components/ILIAS/FAU/Cond/GUI");
        $tpl->setCurrentBlock('export_mail');
        $tpl->setVariable("LOGIN", $ilUser->getLogin());
        ilDatePresentation::setUseRelativeDates(false);
        $tpl->setVariable("DATE", ilDatePresentation::formatDate(new ilDate(time(), IL_CAL_UNIX)));
        $tpl->setVariable("USERNAME", $ilUser->getFullname());
        $tpl->parseCurrentBlock();
        $message = $tpl->get();

        $mail = new ilMail($ilUser->getId());
        $mail_data = new MailDeliveryData(
            'studon@uni-erlangen.de',
            $ilUser->getEmail(),
            '',
            'Antrag auf Teilnehmerdaten-Export',
            $message,
            [],
            false
        );
        $errors = $mail->sendMail($mail_data);
        if ($errors !== []) {
            global $DIC;
            $DIC->language()->loadLanguageModule('mail');
            $formatter = new ilMailErrorFormatter($DIC->language());
            $this->tpl->setOnScreenMessage('failure', $formatter->format($errors));
            $this->showRequestForm();
            return;
        }
            
        $tpl = new ilTemplate("tpl.export_request.html", true, true, "components/ILIAS/FAU/Cond/GUI");
        $tpl->touchBlock('sent_message');
        $this->tpl->setContent($tpl->get());
        if ($this->form_action === null) {
            $this->tpl->printToStdout();
        }
    }
}
