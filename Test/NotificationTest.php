<?php

namespace KanboardTests\units;

require_once 'tests/units/Base.php';

use Kanboard\Core\Security\Role;
use Kanboard\Model\CommentModel;
use Kanboard\Model\ConfigModel;
use Kanboard\Model\ProjectMetadataModel;
use Kanboard\Model\ProjectModel;
use Kanboard\Model\TaskCreationModel;
use Kanboard\Model\TaskFinderModel;
use Kanboard\Model\TaskModel;
use Kanboard\Model\UserMetadataModel;
use Kanboard\Model\UserModel;
use Kanboard\Plugin\SMSTunnel\Model\SmsTunnelModel;
use Kanboard\Plugin\SMSTunnel\Notification\SmsTunnel;

class NotificationTest extends Base
{
    /** @var array */
    private $event;

    /** @var array */
    private $project;

    /** @var array */
    private $user = array('id' => 1, 'username' => 'admin', 'name' => 'Ana Pop', 'language' => '');

    protected function setUp(): void
    {
        parent::setUp();
        $this->container['smsTunnelModel'] = new SmsTunnelModel($this->container);

        $projectModel = new ProjectModel($this->container);
        $taskCreationModel = new TaskCreationModel($this->container);
        $taskFinderModel = new TaskFinderModel($this->container);

        $projectId = $projectModel->create(array('name' => 'Shop'));
        $taskId = $taskCreationModel->create(array('project_id' => $projectId, 'title' => 'Fix the checkout button'));

        $this->project = $projectModel->getById($projectId);
        $this->event = array('task_id' => $taskId, 'task' => $taskFinderModel->getDetails($taskId));
    }

    private function config(array $values)
    {
        $configModel = new ConfigModel($this->container);
        $this->assertTrue($configModel->save($values));
        $this->container['memoryCache']->flush();
    }

    /**
     * @param int   $times     how many texts are expected
     * @param array $payloads  their {to, message}, in order
     */
    private function expectTexts($times, array $payloads = array())
    {
        $this->container['httpClient'] = $this
            ->getMockBuilder('\Kanboard\Core\Http\Client')
            ->setConstructorArgs(array($this->container))
            ->onlyMethods(array('postJson', 'postJsonAsync'))
            ->getMock();

        $this->container['httpClient']->expects($this->never())->method('postJson');
        $expectation = $this->container['httpClient']->expects($this->exactly($times))->method('postJsonAsync');

        if ($times === 1 && count($payloads) === 1) {
            $expectation->with($this->stringEndsWith('/api/v1/sms/send'), $payloads[0], $this->anything());
        }
    }

    public function testProjectText()
    {
        $this->config(array('smstunnel_api_key' => 'a-key'));
        $metadata = new ProjectMetadataModel($this->container);
        $metadata->save($this->project['id'], array('smstunnel_number' => '+44 7700 900 456'));

        $this->expectTexts(1, array(array('to' => '+447700900456', 'message' => '[Shop] New task #1: Fix the checkout button')));

        $notification = new SmsTunnel($this->container);
        $notification->notifyProject($this->project, TaskModel::EVENT_CREATE, $this->event);
    }

    public function testProjectGetsNothingForAnEventThatIsNotTicked()
    {
        $this->config(array('smstunnel_api_key' => 'a-key'));
        $metadata = new ProjectMetadataModel($this->container);
        $metadata->save($this->project['id'], array('smstunnel_number' => '+447700900456', 'smstunnel_ev_created' => 0));

        $this->expectTexts(0);

        $notification = new SmsTunnel($this->container);
        $notification->notifyProject($this->project, TaskModel::EVENT_CREATE, $this->event);
        $notification->notifyProject($this->project, TaskModel::EVENT_UPDATE, $this->event);
        $notification->notifyProject($this->project, TaskModel::EVENT_CLOSE, $this->event);
    }

    public function testAPersonalProjectNeedsTheAdministratorsSwitchForUsers()
    {
        $this->config(array('smstunnel_api_key' => 'a-key'));

        $projectModel = new ProjectModel($this->container);
        $taskCreationModel = new TaskCreationModel($this->container);
        $taskFinderModel = new TaskFinderModel($this->container);

        $projectId = $projectModel->create(array('name' => 'Mine', 'is_private' => 1), 1);
        $taskId = $taskCreationModel->create(array('project_id' => $projectId, 'title' => 'Buy milk'));
        $project = $projectModel->getById($projectId);
        $event = array('task_id' => $taskId, 'task' => $taskFinderModel->getDetails($taskId));

        $metadata = new ProjectMetadataModel($this->container);
        $metadata->save($projectId, array('smstunnel_number' => '+447700900789'));

        $this->assertEquals(1, $project['is_private']);
        $this->assertFalse($this->container['smsTunnelModel']->projectAllowed($project));
        $this->assertTrue($this->container['smsTunnelModel']->projectAllowed($this->project), 'a shared project needs no switch');

        $notification = new SmsTunnel($this->container);

        $this->expectTexts(0);
        $notification->notifyProject($project, TaskModel::EVENT_CREATE, $event);

        $this->config(array('smstunnel_user_texts' => 1));
        $this->assertTrue($this->container['smsTunnelModel']->projectAllowed($project));

        $this->expectTexts(1, array(array('to' => '+447700900789', 'message' => '[Mine] New task #'.$taskId.': Buy milk')));
        $notification->notifyProject($project, TaskModel::EVENT_CREATE, $event);
    }

    public function testAProjectGetsNoCommentWrittenForManagersOrAdministrators()
    {
        $this->config(array('smstunnel_api_key' => 'a-key'));
        $metadata = new ProjectMetadataModel($this->container);
        $metadata->save($this->project['id'], array('smstunnel_number' => '+447700900456', 'smstunnel_ev_other' => 1));
        $notification = new SmsTunnel($this->container);

        foreach (array(Role::APP_MANAGER, Role::APP_ADMIN, 'something-new') as $visibility) {
            $event = $this->event;
            $event['comment'] = array('id' => 1, 'task_id' => 1, 'user_id' => 1, 'comment' => 'The client has not paid.', 'visibility' => $visibility);

            $this->expectTexts(0);
            $notification->notifyProject($this->project, CommentModel::EVENT_CREATE, $event);
            $notification->notifyProject($this->project, CommentModel::EVENT_UPDATE, $event);
            $notification->notifyProject($this->project, CommentModel::EVENT_DELETE, $event);
        }

        // A comment for everybody, with the field (new Kanboard) and without it (old Kanboard).
        $event = $this->event;
        $event['comment'] = array('id' => 1, 'task_id' => 1, 'user_id' => 1, 'comment' => 'Paid.', 'visibility' => Role::APP_USER);
        $this->expectTexts(1, array(array('to' => '+447700900456', 'message' => '[Shop] New comment on task #1 (Fix the checkout button): Paid.')));
        $notification->notifyProject($this->project, CommentModel::EVENT_CREATE, $event);

        unset($event['comment']['visibility']);
        $this->expectTexts(1, array(array('to' => '+447700900456', 'message' => '[Shop] New comment on task #1 (Fix the checkout button): Paid.')));
        $notification->notifyProject($this->project, CommentModel::EVENT_CREATE, $event);
    }

    public function testAUserGetsOnlyTheCommentsTheirRoleMayRead()
    {
        $this->config(array('smstunnel_api_key' => 'a-key', 'smstunnel_user_texts' => 1));

        $userModel = new UserModel($this->container);
        $plainId = $userModel->create(array('username' => 'plain', 'role' => Role::APP_USER));
        $managerId = $userModel->create(array('username' => 'boss', 'role' => Role::APP_MANAGER));

        $metadata = new UserMetadataModel($this->container);
        $metadata->save(1, array('smstunnel_number' => '+447700900001'));
        $metadata->save($plainId, array('smstunnel_number' => '+447700900002'));
        $metadata->save($managerId, array('smstunnel_number' => '+447700900003'));

        $notification = new SmsTunnel($this->container);
        // Who gets a text, by the comment's visibility. The users come once with their role (Kanboard 1.2.58
        // and later hand it over) and once without (older Kanboard: the plugin looks it up).
        $expected = array(
            Role::APP_USER    => array(1 => true, $plainId => true, $managerId => true),
            Role::APP_MANAGER => array(1 => true, $plainId => false, $managerId => true),
            Role::APP_ADMIN   => array(1 => true, $plainId => false, $managerId => false),
            'something-new'   => array(1 => true, $plainId => false, $managerId => false),
        );
        $roles = array(1 => Role::APP_ADMIN, $plainId => Role::APP_USER, $managerId => Role::APP_MANAGER);

        foreach ($expected as $visibility => $readers) {
            $event = $this->event;
            $event['comment'] = array('id' => 1, 'task_id' => 1, 'user_id' => 9, 'comment' => 'The client has not paid.', 'visibility' => $visibility);

            foreach ($readers as $userId => $reads) {
                foreach (array(true, false) as $withRole) {
                    $user = array('id' => $userId, 'username' => 'u'.$userId, 'language' => '');

                    if ($withRole) {
                        $user['role'] = $roles[$userId];
                    }

                    $this->expectTexts($reads ? 2 : 0);
                    $notification->notifyUser($user, CommentModel::EVENT_CREATE, $event);
                    $notification->notifyUser($user, CommentModel::EVENT_USER_MENTION, $event);
                }
            }
        }
    }

    public function testNothingWithoutAKeyOrWithoutAProperNumber()
    {
        $metadata = new ProjectMetadataModel($this->container);
        $metadata->save($this->project['id'], array('smstunnel_number' => '+447700900456'));
        $notification = new SmsTunnel($this->container);

        $this->expectTexts(0);
        $notification->notifyProject($this->project, TaskModel::EVENT_CREATE, $this->event);

        $this->config(array('smstunnel_api_key' => 'a-key'));
        $metadata->save($this->project['id'], array('smstunnel_number' => '07700 900456'));
        $notification->notifyProject($this->project, TaskModel::EVENT_CREATE, $this->event);

        $metadata->save($this->project['id'], array('smstunnel_number' => ''));
        $notification->notifyProject($this->project, TaskModel::EVENT_CREATE, $this->event);
    }

    public function testUserTextNeedsTheAdministratorsSwitch()
    {
        $this->config(array('smstunnel_api_key' => 'a-key'));
        $metadata = new UserMetadataModel($this->container);
        $metadata->save($this->user['id'], array('smstunnel_number' => '+447700900123'));

        $this->expectTexts(0);

        $notification = new SmsTunnel($this->container);
        $notification->notifyUser($this->user, TaskModel::EVENT_CREATE, $this->event);
    }

    public function testUserText()
    {
        $this->config(array('smstunnel_api_key' => 'a-key', 'smstunnel_user_texts' => 1));
        $metadata = new UserMetadataModel($this->container);
        $metadata->save($this->user['id'], array('smstunnel_number' => '+447700900123'));

        $this->expectTexts(1, array(array('to' => '+447700900123', 'message' => '[Shop] New task #1: Fix the checkout button')));

        $notification = new SmsTunnel($this->container);
        $notification->notifyUser($this->user, TaskModel::EVENT_CREATE, $this->event);
    }

    public function testOverdueTasksOfAUser()
    {
        $this->config(array('smstunnel_api_key' => 'a-key', 'smstunnel_user_texts' => 1));
        $metadata = new UserMetadataModel($this->container);
        $metadata->save($this->user['id'], array('smstunnel_number' => '+447700900123'));

        $event = array(
            'tasks' => array(
                array('id' => 4, 'title' => 'Pay the invoice', 'project_id' => 1),
                array('id' => 7, 'title' => 'Call the supplier', 'project_id' => 1),
            ),
            'project_name' => 'Shop',
        );

        $this->expectTexts(1, array(array('to' => '+447700900123', 'message' => '[Shop] 2 overdue tasks: #4 Pay the invoice, #7 Call the supplier')));

        $notification = new SmsTunnel($this->container);
        $notification->notifyUser($this->user, TaskModel::EVENT_OVERDUE, $event);
    }

    public function testACommentThatMentionsTheUserIsLeftToTheMentionEvent()
    {
        $this->config(array('smstunnel_api_key' => 'a-key', 'smstunnel_user_texts' => 1));
        $metadata = new UserMetadataModel($this->container);
        $metadata->save($this->user['id'], array('smstunnel_number' => '+447700900123'));

        $event = $this->event;
        $event['comment'] = array('id' => 1, 'task_id' => 1, 'user_id' => 2, 'comment' => '@admin it is urgent');

        // The comment event is skipped, the mention event sends the one text.
        $this->expectTexts(1, array(array('to' => '+447700900123', 'message' => '[Shop] You were mentioned in a comment on the task #1 (Fix the checkout button): @admin it is urgent')));

        $notification = new SmsTunnel($this->container);
        $notification->notifyUser($this->user, CommentModel::EVENT_CREATE, $event);
        $notification->notifyUser($this->user, CommentModel::EVENT_USER_MENTION, $event);
    }

    public function testACommentThatMentionsTheUserIsSentWhenMentionsAreNotTicked()
    {
        $this->config(array('smstunnel_api_key' => 'a-key', 'smstunnel_user_texts' => 1));
        $metadata = new UserMetadataModel($this->container);
        $metadata->save($this->user['id'], array('smstunnel_number' => '+447700900123', 'smstunnel_ev_mention' => 0));

        $event = $this->event;
        $event['comment'] = array('id' => 1, 'task_id' => 1, 'user_id' => 2, 'comment' => '@admin it is urgent');

        $this->expectTexts(1, array(array('to' => '+447700900123', 'message' => '[Shop] New comment on task #1 (Fix the checkout button): @admin it is urgent')));

        $notification = new SmsTunnel($this->container);
        $notification->notifyUser($this->user, CommentModel::EVENT_CREATE, $event);
        $notification->notifyUser($this->user, CommentModel::EVENT_USER_MENTION, $event);
    }

    public function testACommentThatMentionsSomebodyElseIsSent()
    {
        $this->config(array('smstunnel_api_key' => 'a-key', 'smstunnel_user_texts' => 1));
        $metadata = new UserMetadataModel($this->container);
        $metadata->save($this->user['id'], array('smstunnel_number' => '+447700900123'));

        $event = $this->event;
        $event['comment'] = array('id' => 1, 'task_id' => 1, 'user_id' => 2, 'comment' => '@administrator and @bob, please look');

        $this->expectTexts(1);

        $notification = new SmsTunnel($this->container);
        $notification->notifyUser($this->user, CommentModel::EVENT_CREATE, $event);
    }
}
