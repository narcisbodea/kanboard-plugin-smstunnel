<?php

namespace Kanboard\Plugin\SMSTunnel\Notification;

use Kanboard\Core\Base;
use Kanboard\Core\Notification\NotificationInterface;
use Kanboard\Model\CommentModel;
use Kanboard\Model\TaskModel;

/**
 * SMSTunnel Notification
 *
 * One text for an event: to the user's own number (user notifications) or to the project's number
 * (project notifications). Kanboard decides who is notified; this class checks that a number is saved,
 * that the event was chosen in the settings, and that a comment for managers or administrators only
 * goes to nobody else (Kanboard does this itself only from 1.2.58 on).
 *
 * @package  smstunnel
 * @author   NARBOWEB SRL
 */
class SmsTunnel extends Base implements NotificationInterface
{
    /**
     * Send notification to a user
     *
     * @access public
     * @param  array     $user
     * @param  string    $eventName
     * @param  array     $eventData
     */
    public function notifyUser(array $user, $eventName, array $eventData)
    {
        if (! $this->smsTunnelModel->usersAllowed() || ! $this->smsTunnelModel->canSeeComment($user, $eventData)) {
            return;
        }

        $settings = $this->userMetadataModel->getAll($user['id']);

        // A comment that mentions this user makes two events, the comment and the mention. One text is enough.
        if ($eventName === CommentModel::EVENT_CREATE && $this->isMentioned($user, $eventData) && $this->smsTunnelModel->isChosen($settings, CommentModel::EVENT_USER_MENTION)) {
            return;
        }

        $this->notify($settings, $eventName, $eventData);
    }

    /**
     * Send notification to a project
     *
     * @access public
     * @param  array     $project
     * @param  string    $eventName
     * @param  array     $eventData
     */
    public function notifyProject(array $project, $eventName, array $eventData)
    {
        // A project's number is set by its managers, for everybody's eyes: it gets no comment written
        // for managers or administrators only.
        if (! $this->smsTunnelModel->projectAllowed($project) || ! $this->smsTunnelModel->isOpenComment($eventData)) {
            return;
        }

        $this->notify($this->projectMetadataModel->getAll($project['id']), $eventName, $eventData, $project['name']);
    }

    /**
     * @access protected
     * @param  array     $settings     The user's or the project's metadata
     * @param  string    $eventName
     * @param  array     $eventData
     * @param  string    $projectName
     */
    protected function notify(array $settings, $eventName, array $eventData, $projectName = '')
    {
        if (! $this->smsTunnelModel->hasKey()) {
            return;
        }

        $number = $this->smsTunnelModel->normalizeNumber(isset($settings['smstunnel_number']) ? $settings['smstunnel_number'] : '');

        if ($number === '' || ! $this->smsTunnelModel->isChosen($settings, $eventName)) {
            return;
        }

        if ($projectName === '') {
            $projectName = $this->getProjectName($eventName, $eventData);
        }

        $this->smsTunnelModel->send($number, $this->smsTunnelModel->buildText($projectName, $eventName, $eventData));
    }

    /**
     * True when the comment of this event mentions the user, read the way Kanboard reads mentions
     *
     * @access protected
     * @param  array     $user
     * @param  array     $eventData
     * @return bool
     */
    protected function isMentioned(array $user, array $eventData)
    {
        if (empty($user['username']) || empty($eventData['comment']['comment'])) {
            return false;
        }

        if (! preg_match_all('/@([^\s,!:?]+)/', (string) $eventData['comment']['comment'], $matches)) {
            return false;
        }

        return in_array($user['username'], $matches[1], true);
    }

    /**
     * @access protected
     * @param  string    $eventName
     * @param  array     $eventData
     * @return string
     */
    protected function getProjectName($eventName, array $eventData)
    {
        if ($eventName === TaskModel::EVENT_OVERDUE) {
            return isset($eventData['project_name']) ? (string) $eventData['project_name'] : '';
        }

        if (! empty($eventData['task']['project_name'])) {
            return (string) $eventData['task']['project_name'];
        }

        if (! empty($eventData['task']['project_id'])) {
            $project = $this->projectModel->getById($eventData['task']['project_id']);

            return empty($project['name']) ? '' : (string) $project['name'];
        }

        return '';
    }
}
