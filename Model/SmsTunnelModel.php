<?php

namespace Kanboard\Plugin\SMSTunnel\Model;

use Kanboard\Core\Base;
use Kanboard\Core\Security\Role;
use Kanboard\Model\CommentModel;
use Kanboard\Model\TaskModel;

/**
 * What the plugin knows: who may get a text, for which events, with which words, and how it goes out.
 *
 * @package  smstunnel
 * @author   NARBOWEB SRL
 */
class SmsTunnelModel extends Base
{
    /**
     * The choices of the settings forms, and the Kanboard events behind each one.
     * An event that is in none of them belongs to "other".
     */
    const EVENTS = array(
        'created'  => array(TaskModel::EVENT_CREATE),
        'assigned' => array(TaskModel::EVENT_ASSIGNEE_CHANGE),
        'moved'    => array(TaskModel::EVENT_MOVE_COLUMN),
        'closed'   => array(TaskModel::EVENT_CLOSE, TaskModel::EVENT_OPEN),
        'comment'  => array(CommentModel::EVENT_CREATE),
        'mention'  => array(TaskModel::EVENT_USER_MENTION, CommentModel::EVENT_USER_MENTION),
        'overdue'  => array(TaskModel::EVENT_OVERDUE),
    );

    /**
     * What is ticked before anybody has saved the form.
     */
    const DEFAULTS = array(
        'created'  => true,
        'assigned' => true,
        'moved'    => false,
        'closed'   => false,
        'comment'  => true,
        'mention'  => true,
        'overdue'  => true,
        'other'    => false,
    );

    /**
     * Where the texts are handed over. Another address can be set in Kanboard's config.php
     * with the constant SMSTUNNEL_API_URL (for tests).
     */
    const API_URL = 'https://smstunnel.io';

    /**
     * The longest text, in characters, before the link. Another length can be set in Kanboard's config.php
     * with the constant SMSTUNNEL_MAX_LENGTH.
     */
    const MAX_LENGTH = 320;

    /**
     * The longest text SMSTunnel's API takes, counted its way (UTF-16 units)
     */
    const API_MAX_LENGTH = 1600;

    /**
     * True when an administrator has saved an API key
     *
     * @return bool
     */
    public function hasKey()
    {
        return trim((string) $this->configModel->get('smstunnel_api_key')) !== '';
    }

    /**
     * True when an administrator lets each user get texts on their own number
     *
     * @return bool
     */
    public function usersAllowed()
    {
        return (int) $this->configModel->get('smstunnel_user_texts', 0) === 1;
    }

    /**
     * True when this project may have a number. A personal project belongs to one user, so its number
     * is that user's number: it needs the administrator's switch for users.
     *
     * @param  array $project
     * @return bool
     */
    public function projectAllowed(array $project)
    {
        return empty($project['is_private']) || $this->usersAllowed();
    }

    /**
     * True when the event has no comment, or a comment that everybody who sees the task may read
     * ("Standard users"). A Kanboard without comment visibility has only such comments.
     *
     * @param  array $eventData
     * @return bool
     */
    public function isOpenComment(array $eventData)
    {
        return ! isset($eventData['comment']['visibility']) || $eventData['comment']['visibility'] === Role::APP_USER;
    }

    /**
     * True when the application role of this user lets them read the comment of the event.
     * Kanboard checks this itself from 1.2.58 on; before that, a notification went to everybody.
     *
     * @param  array $user
     * @param  array $eventData
     * @return bool
     */
    public function canSeeComment(array $user, array $eventData)
    {
        if ($this->isOpenComment($eventData)) {
            return true;
        }

        if (empty($user['role'])) {
            $row = empty($user['id']) ? null : $this->userModel->getById($user['id']);
            $user['role'] = empty($row['role']) ? '' : $row['role'];
        }

        if ($eventData['comment']['visibility'] === Role::APP_MANAGER) {
            return $user['role'] === Role::APP_MANAGER || $user['role'] === Role::APP_ADMIN;
        }

        return $user['role'] === Role::APP_ADMIN;
    }

    /**
     * A phone number as SMSTunnel takes it: + and the country code, digits only.
     * Returns an empty string for anything else. The plugin never guesses a country.
     *
     * @param  mixed $number
     * @return string
     */
    public function normalizeNumber($number)
    {
        $number = preg_replace('/[\s().\/-]+/', '', trim((string) $number));

        return preg_match('/^\+[1-9][0-9]{6,14}$/', (string) $number) === 1 ? $number : '';
    }

    /**
     * The choice an event belongs to
     *
     * @param  string $eventName
     * @return string
     */
    public function getGroup($eventName)
    {
        foreach (self::EVENTS as $group => $events) {
            if (in_array($eventName, $events, true)) {
                return $group;
            }
        }

        return 'other';
    }

    /**
     * The choices as saved for a user or a project (metadata), with the defaults for what was never saved
     *
     * @param  array $settings
     * @return array  choice => bool
     */
    public function getChoices(array $settings)
    {
        $choices = array();

        foreach (self::DEFAULTS as $group => $default) {
            $name = 'smstunnel_ev_'.$group;
            $choices[$group] = isset($settings[$name]) && $settings[$name] !== '' ? (int) $settings[$name] === 1 : $default;
        }

        return $choices;
    }

    /**
     * True when these settings ask for a text for this event
     *
     * @param  array  $settings
     * @param  string $eventName
     * @return bool
     */
    public function isChosen(array $settings, $eventName)
    {
        $choices = $this->getChoices($settings);

        return $choices[$this->getGroup($eventName)];
    }

    /**
     * The words of the text: [project] what happened (the task's title), and the comment for a new comment
     *
     * @param  string $projectName
     * @param  string $eventName
     * @param  array  $eventData
     * @return string
     */
    public function buildText($projectName, $eventName, array $eventData)
    {
        if ($this->userSession->isLogged()) {
            $title = $this->notificationModel->getTitleWithAuthor($this->helper->user->getFullname(), $eventName, $eventData);
        } else {
            $title = $this->notificationModel->getTitleWithoutAuthor($eventName, $eventData);
        }

        $text = trim((string) $projectName) === '' ? $title : '['.$projectName.'] '.$title;

        if ($eventName === TaskModel::EVENT_OVERDUE) {
            // One text for all of a user's overdue tasks, not one for each.
            if (isset($eventData['tasks']) && count($eventData['tasks']) > 1) {
                $names = array();

                foreach ($eventData['tasks'] as $task) {
                    $names[] = '#'.$task['id'].' '.$task['title'];
                }

                $text .= ': '.implode(', ', $names);
            }
        } else {
            $taskTitle = isset($eventData['task']['title']) ? (string) $eventData['task']['title'] : '';

            if ($taskTitle !== '' && strpos($title, $taskTitle) === false) {
                $text .= ' ('.$taskTitle.')';
            }

            $withWords = array(CommentModel::EVENT_CREATE, CommentModel::EVENT_USER_MENTION);

            if (in_array($eventName, $withWords, true) && ! empty($eventData['comment']['comment'])) {
                $text .= ': '.$eventData['comment']['comment'];
            }
        }

        $text = $this->cut($this->oneLine($text), $this->getMaxLength());
        $link = $this->getTaskLink($eventName, $eventData);

        // SMSTunnel refuses a text over its own limit. This matters only when the length was set very high.
        for ($round = 0; $round < 20; $round++) {
            $over = $this->units($link === '' ? $text : $text.' '.$link) - self::API_MAX_LENGTH;

            if ($over <= 0) {
                break;
            }

            // A character is one or two units for the API: take away half of what is over, then look again.
            $text = $this->cut($text, max(1, mb_strlen($text, 'UTF-8') - (int) ceil($over / 2)));
        }

        return $link === '' ? $text : $text.' '.$link;
    }

    /**
     * The task's address, when an administrator asked for it and Kanboard knows its own address.
     * Overdue tasks come as a list, without one task to link to.
     *
     * @param  string $eventName
     * @param  array  $eventData
     * @return string
     */
    public function getTaskLink($eventName, array $eventData)
    {
        if ((int) $this->configModel->get('smstunnel_task_link', 0) !== 1 || trim((string) $this->configModel->get('application_url')) === '') {
            return '';
        }

        if (empty($eventData['task']['id']) || empty($eventData['task']['project_id'])) {
            return '';
        }

        return $this->helper->url->to(
            'TaskViewController',
            'show',
            array('task_id' => $eventData['task']['id'], 'project_id' => $eventData['task']['project_id']),
            '',
            true
        );
    }

    /**
     * Hand a text to SMSTunnel the way Kanboard sends its other notifications:
     * through the queue when one is set up, during the request otherwise.
     *
     * @param string $number  already normalized
     * @param string $text
     */
    public function send($number, $text)
    {
        $this->httpClient->postJsonAsync($this->getSendUrl(), array('to' => $number, 'message' => $text), $this->getHeaders());
    }

    /**
     * Send a text now and say how it went (the "Send a test text" links)
     *
     * @param  string $number  already normalized
     * @param  string $text
     * @return array  [bool sent, string what SMSTunnel answered when it was not]
     */
    public function sendNow($number, $text)
    {
        $body = $this->httpClient->postJson($this->getSendUrl(), array('to' => $number, 'message' => $text), $this->getHeaders());
        $answer = json_decode((string) $body, true);

        if (is_array($answer) && ! empty($answer['success'])) {
            return array(true, '');
        }

        $message = '';

        if (is_array($answer) && isset($answer['message'])) {
            $message = is_array($answer['message']) ? implode(' ', array_map('strval', $answer['message'])) : (string) $answer['message'];
        }

        return array(false, $message);
    }

    /**
     * @return string
     */
    protected function getSendUrl()
    {
        return rtrim(defined('SMSTUNNEL_API_URL') ? (string) SMSTUNNEL_API_URL : self::API_URL, '/').'/api/v1/sms/send';
    }

    /**
     * @return int
     */
    protected function getMaxLength()
    {
        $length = defined('SMSTUNNEL_MAX_LENGTH') ? (int) SMSTUNNEL_MAX_LENGTH : self::MAX_LENGTH;

        return $length < 1 ? self::MAX_LENGTH : min($length, self::API_MAX_LENGTH);
    }

    /**
     * @return string[]
     */
    protected function getHeaders()
    {
        return array(
            'X-API-Key: '.trim((string) $this->configModel->get('smstunnel_api_key')),
            'Accept: application/json',
            // One key for one text: if a queue runs the same job twice, SMSTunnel still sends it once.
            'Idempotency-Key: '.bin2hex(random_bytes(16)),
        );
    }

    /**
     * @param  string $text
     * @param  int    $length
     * @return string
     */
    protected function cut($text, $length)
    {
        if (mb_strlen($text, 'UTF-8') <= $length) {
            return $text;
        }

        if ($length <= 3) {
            return mb_substr($text, 0, max(0, $length), 'UTF-8');
        }

        // Three plain dots, not the single "…" character: that one is outside the basic SMS alphabet,
        // and a text that has it takes more parts.
        return rtrim(mb_substr($text, 0, $length - 3, 'UTF-8')).'...';
    }

    /**
     * The text on one line, with single spaces
     *
     * @param  string $text
     * @return string
     */
    protected function oneLine($text)
    {
        $line = preg_replace('/\s+/u', ' ', $text);

        if ($line === null) {
            // Not valid UTF-8: still tidy what can be tidied.
            $line = (string) preg_replace('/\s+/', ' ', $text);
        }

        return trim($line);
    }

    /**
     * The length of a text the way SMSTunnel's API counts it
     *
     * @param  string $text
     * @return int
     */
    protected function units($text)
    {
        return (int) (strlen(mb_convert_encoding($text, 'UTF-16LE', 'UTF-8')) / 2);
    }
}
