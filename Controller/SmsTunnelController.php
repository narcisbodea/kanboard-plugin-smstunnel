<?php

namespace Kanboard\Plugin\SMSTunnel\Controller;

use Kanboard\Controller\BaseController;
use Kanboard\Core\Controller\AccessForbiddenException;

/**
 * The "Send a test text" links of the user and project settings.
 *
 * A test goes only to the number already saved on that page, so the link can not be pointed at
 * another number. Each link carries Kanboard's CSRF token, which belongs to the session of who is signed in.
 *
 * @package  smstunnel
 * @author   NARBOWEB SRL
 */
class SmsTunnelController extends BaseController
{
    /**
     * A test text to a user's saved number (the user, or an administrator)
     */
    public function testUser()
    {
        $this->checkCSRFParam();
        $user = $this->getUser();

        if (! $this->smsTunnelModel->usersAllowed()) {
            throw new AccessForbiddenException();
        }

        $this->sendTest(
            $this->userMetadataModel->get($user['id'], 'smstunnel_number'),
            $this->helper->url->to('UserViewController', 'integrations', array('user_id' => $user['id']))
        );
    }

    /**
     * A test text to a project's saved number (project managers, see Plugin.php)
     */
    public function testProject()
    {
        $this->checkCSRFParam();
        $project = $this->getProject();

        if (! $this->smsTunnelModel->projectAllowed($project)) {
            throw new AccessForbiddenException();
        }

        $this->sendTest(
            $this->projectMetadataModel->get($project['id'], 'smstunnel_number'),
            $this->helper->url->to('ProjectViewController', 'integrations', array('project_id' => $project['id']))
        );
    }

    /**
     * @param string $savedNumber
     * @param string $backTo
     */
    protected function sendTest($savedNumber, $backTo)
    {
        $number = $this->smsTunnelModel->normalizeNumber($savedNumber);

        if (! $this->smsTunnelModel->hasKey()) {
            $this->flash->failure(t('The SMSTunnel API key is not set yet.'));
        } elseif ($number === '') {
            $this->flash->failure(t('Save a phone number first, with + and the country code.'));
        } else {
            list($sent, $answer) = $this->smsTunnelModel->sendNow($number, e('Test from Kanboard: your notifications will arrive like this text.'));

            if ($sent) {
                $this->flash->success(t('Test text handed to SMSTunnel for %s.', $number));
            } else {
                $this->flash->failure(trim(t('SMSTunnel did not take the text.').' '.$answer));
            }
        }

        $this->response->redirect($backTo);
    }
}
