<?php

namespace KanboardTests\units;

require_once 'tests/units/Base.php';

use Kanboard\Model\CommentModel;
use Kanboard\Model\ConfigModel;
use Kanboard\Model\ProjectModel;
use Kanboard\Model\TaskCreationModel;
use Kanboard\Model\TaskFinderModel;
use Kanboard\Model\TaskModel;
use Kanboard\Plugin\SMSTunnel\Model\SmsTunnelModel;

class SmsTunnelModelTest extends Base
{
    /** @var SmsTunnelModel */
    private $model;

    protected function setUp(): void
    {
        parent::setUp();
        $this->model = new SmsTunnelModel($this->container);
        $this->container['smsTunnelModel'] = $this->model;
    }

    private function config(array $values)
    {
        $configModel = new ConfigModel($this->container);
        $this->assertTrue($configModel->save($values));
        $this->container['memoryCache']->flush();
    }

    private function taskEvent($title = 'Fix the checkout button')
    {
        $projectModel = new ProjectModel($this->container);
        $taskCreationModel = new TaskCreationModel($this->container);
        $taskFinderModel = new TaskFinderModel($this->container);

        $projectId = $projectModel->create(array('name' => 'Shop'));
        $taskId = $taskCreationModel->create(array('project_id' => $projectId, 'title' => $title));

        return array('task_id' => $taskId, 'task' => $taskFinderModel->getDetails($taskId));
    }

    public function testNumbers()
    {
        $this->assertSame('+447700900123', $this->model->normalizeNumber('+447700900123'));
        $this->assertSame('+447700900123', $this->model->normalizeNumber(' +44 (7700) 900-123 '));
        $this->assertSame('+447700900123', $this->model->normalizeNumber('+44.7700.900/123'));
        $this->assertSame('', $this->model->normalizeNumber('07700 900123'), 'no country code: the plugin never guesses one');
        $this->assertSame('', $this->model->normalizeNumber('00447700900123'));
        $this->assertSame('', $this->model->normalizeNumber('447700900123'), 'the + is not optional');
        $this->assertSame('', $this->model->normalizeNumber('+0447700900123'));
        $this->assertSame('', $this->model->normalizeNumber('+44123'));
        $this->assertSame('', $this->model->normalizeNumber('+4477009001234567'));
        $this->assertSame('', $this->model->normalizeNumber('+44 7700 900 12a'));
        $this->assertSame('', $this->model->normalizeNumber(''));
        $this->assertSame('', $this->model->normalizeNumber(null));
    }

    public function testKeyAndSwitch()
    {
        $this->assertFalse($this->model->hasKey());
        $this->assertFalse($this->model->usersAllowed());

        $this->config(array('smstunnel_api_key' => '  ', 'smstunnel_user_texts' => 0));
        $this->assertFalse($this->model->hasKey());
        $this->assertFalse($this->model->usersAllowed());

        $this->config(array('smstunnel_api_key' => 'a-key', 'smstunnel_user_texts' => 1));
        $this->assertTrue($this->model->hasKey());
        $this->assertTrue($this->model->usersAllowed());
    }

    public function testEventsAndChoices()
    {
        $this->assertSame('created', $this->model->getGroup(TaskModel::EVENT_CREATE));
        $this->assertSame('assigned', $this->model->getGroup(TaskModel::EVENT_ASSIGNEE_CHANGE));
        $this->assertSame('moved', $this->model->getGroup(TaskModel::EVENT_MOVE_COLUMN));
        $this->assertSame('closed', $this->model->getGroup(TaskModel::EVENT_CLOSE));
        $this->assertSame('closed', $this->model->getGroup(TaskModel::EVENT_OPEN));
        $this->assertSame('comment', $this->model->getGroup(CommentModel::EVENT_CREATE));
        $this->assertSame('mention', $this->model->getGroup(TaskModel::EVENT_USER_MENTION));
        $this->assertSame('mention', $this->model->getGroup(CommentModel::EVENT_USER_MENTION));
        $this->assertSame('overdue', $this->model->getGroup(TaskModel::EVENT_OVERDUE));
        $this->assertSame('other', $this->model->getGroup(TaskModel::EVENT_UPDATE));
        $this->assertSame('other', $this->model->getGroup(TaskModel::EVENT_MOVE_POSITION));
        $this->assertSame('other', $this->model->getGroup(CommentModel::EVENT_UPDATE));
        $this->assertSame('other', $this->model->getGroup('subtask.create'));

        $defaults = array('created' => true, 'assigned' => true, 'moved' => false, 'closed' => false, 'comment' => true, 'mention' => true, 'overdue' => true, 'other' => false);
        $this->assertSame($defaults, $this->model->getChoices(array()));
        $this->assertSame($defaults, $this->model->getChoices(array('smstunnel_ev_created' => '', 'smstunnel_number' => '+447700900123')));

        $saved = array('smstunnel_ev_created' => '0', 'smstunnel_ev_moved' => '1', 'smstunnel_ev_other' => 1);
        $this->assertFalse($this->model->isChosen($saved, TaskModel::EVENT_CREATE));
        $this->assertTrue($this->model->isChosen($saved, TaskModel::EVENT_MOVE_COLUMN));
        $this->assertTrue($this->model->isChosen($saved, 'subtask.create'));
        $this->assertTrue($this->model->isChosen($saved, CommentModel::EVENT_CREATE), 'what was never saved keeps its default');
        $this->assertFalse($this->model->isChosen($saved, TaskModel::EVENT_CLOSE));
    }

    public function testTextWithoutAndWithAnAuthor()
    {
        $event = $this->taskEvent();

        // Nobody is signed in (a worker, the command line): Kanboard's title already has the task's title.
        $this->assertSame('[Shop] New task #1: Fix the checkout button', $this->model->buildText('Shop', TaskModel::EVENT_CREATE, $event));
        $this->assertSame('[Shop] Task #1 closed (Fix the checkout button)', $this->model->buildText('Shop', TaskModel::EVENT_CLOSE, $event));
        $this->assertSame('Task #1 closed (Fix the checkout button)', $this->model->buildText('', TaskModel::EVENT_CLOSE, $event));

        $_SESSION['user'] = array('id' => 1, 'username' => 'admin', 'name' => 'Ana Pop', 'role' => 'app-admin');
        $this->assertSame('[Shop] Ana Pop created the task #1 (Fix the checkout button)', $this->model->buildText('Shop', TaskModel::EVENT_CREATE, $event));
    }

    public function testTextOfAComment()
    {
        $event = $this->taskEvent();
        $event['comment'] = array('id' => 1, 'task_id' => 1, 'user_id' => 1, 'comment' => "Seen on Android too.\n\n  Can you look today?");
        $_SESSION['user'] = array('id' => 1, 'username' => 'admin', 'name' => 'Ana Pop', 'role' => 'app-admin');

        $this->assertSame(
            '[Shop] Ana Pop commented on the task #1 (Fix the checkout button): Seen on Android too. Can you look today?',
            $this->model->buildText('Shop', CommentModel::EVENT_CREATE, $event)
        );
        $this->assertSame(
            '[Shop] Ana Pop mentioned you in a comment on the task #1 (Fix the checkout button): Seen on Android too. Can you look today?',
            $this->model->buildText('Shop', CommentModel::EVENT_USER_MENTION, $event)
        );
        // An edited or removed comment is announced without its words.
        $this->assertSame('[Shop] Ana Pop updated a comment on the task #1 (Fix the checkout button)', $this->model->buildText('Shop', CommentModel::EVENT_UPDATE, $event));
    }

    public function testTextIsCut()
    {
        $event = $this->taskEvent();
        $event['comment'] = array('id' => 1, 'task_id' => 1, 'user_id' => 1, 'comment' => str_repeat('é', 500));

        $text = $this->model->buildText('Shop', CommentModel::EVENT_CREATE, $event);

        $this->assertSame(320, SmsTunnelModel::MAX_LENGTH, 'the length the README promises');
        $this->assertSame(SmsTunnelModel::MAX_LENGTH, mb_strlen($text, 'UTF-8'));
        $this->assertStringEndsWith('ééé...', $text);
        $this->assertStringNotContainsString('…', $text, 'the one-character ellipsis is outside the basic SMS alphabet');
        $this->assertStringStartsWith('[Shop] New comment on task #1 (Fix the checkout button): ééé', $text);

        $event['comment']['comment'] = str_repeat('word ', 100);
        $text = $this->model->buildText('Shop', CommentModel::EVENT_CREATE, $event);
        $this->assertLessThanOrEqual(SmsTunnelModel::MAX_LENGTH, mb_strlen($text, 'UTF-8'));
        $this->assertStringEndsWith('word...', $text, 'no space before the dots');
    }

    public function testTextNeverGoesOverTheLimitOfTheApi()
    {
        // A model whose length was set as high as it goes.
        $model = new class($this->container) extends SmsTunnelModel {
            protected function getMaxLength()
            {
                return self::API_MAX_LENGTH;
            }
        };
        $units = function ($text) {
            return strlen(mb_convert_encoding($text, 'UTF-16LE', 'UTF-8')) / 2;
        };

        $event = $this->taskEvent();
        $event['comment'] = array('id' => 1, 'task_id' => 1, 'user_id' => 1, 'comment' => str_repeat('😀', 2000));

        // An emoji is one character but two units for the API.
        $text = $model->buildText('Shop', CommentModel::EVENT_CREATE, $event);
        $this->assertLessThanOrEqual(SmsTunnelModel::API_MAX_LENGTH, $units($text));
        $this->assertGreaterThan(SmsTunnelModel::API_MAX_LENGTH - 8, $units($text));
        $this->assertStringEndsWith('😀...', $text);

        // The link comes after the cut and must still fit.
        $this->config(array('smstunnel_task_link' => 1, 'application_url' => 'https://kanboard.example.com/'));
        $link = $model->getTaskLink(CommentModel::EVENT_CREATE, $event);
        $this->assertNotSame('', $link);

        $event['comment']['comment'] = str_repeat('a', 3000);
        $text = $model->buildText('Shop', CommentModel::EVENT_CREATE, $event);
        $this->assertSame(SmsTunnelModel::API_MAX_LENGTH, $units($text));
        $this->assertStringEndsWith('aaa... '.$link, $text);
    }

    public function testOverdueTasksMakeOneText()
    {
        $one = array('tasks' => array(array('id' => 4, 'title' => 'Pay the invoice', 'project_id' => 1)), 'project_name' => 'Shop');
        $this->assertSame('[Shop] Task #4 "Pay the invoice" is overdue', $this->model->buildText('Shop', TaskModel::EVENT_OVERDUE, $one));

        $two = array(
            'tasks' => array(
                array('id' => 4, 'title' => 'Pay the invoice', 'project_id' => 1),
                array('id' => 7, 'title' => 'Call the supplier', 'project_id' => 2),
            ),
            'project_name' => 'Shop, Office',
        );
        $this->assertSame('[Shop, Office] 2 overdue tasks: #4 Pay the invoice, #7 Call the supplier', $this->model->buildText('Shop, Office', TaskModel::EVENT_OVERDUE, $two));
    }

    public function testTheLinkNeedsTheSwitchAndTheApplicationUrl()
    {
        $event = $this->taskEvent();
        $this->assertSame('', $this->model->getTaskLink(TaskModel::EVENT_CREATE, $event));

        $this->config(array('smstunnel_task_link' => 1));
        $this->assertSame('', $this->model->getTaskLink(TaskModel::EVENT_CREATE, $event), 'no application URL, no link');

        $this->config(array('application_url' => 'https://kanboard.example.com/'));
        $link = $this->model->getTaskLink(TaskModel::EVENT_CREATE, $event);
        $this->assertStringStartsWith('https://kanboard.example.com/', $link);
        $this->assertStringContainsString('task_id=1', $link);
        $this->assertSame('[Shop] New task #1: Fix the checkout button '.$link, $this->model->buildText('Shop', TaskModel::EVENT_CREATE, $event));
        $this->assertSame('', $this->model->getTaskLink(TaskModel::EVENT_OVERDUE, array('tasks' => array(array('id' => 1, 'title' => 'x')))));

        $this->config(array('smstunnel_task_link' => 0));
        $this->assertSame('', $this->model->getTaskLink(TaskModel::EVENT_CREATE, $event));
    }

    public function testSendUsesKanboardsQueueAwareCall()
    {
        $this->config(array('smstunnel_api_key' => ' a-key '));

        $this->container['httpClient'] = $this
            ->getMockBuilder('\Kanboard\Core\Http\Client')
            ->setConstructorArgs(array($this->container))
            ->onlyMethods(array('postJson', 'postJsonAsync'))
            ->getMock();

        $seen = array();

        $this->container['httpClient']->expects($this->never())->method('postJson');
        $this->container['httpClient']
            ->expects($this->exactly(2))
            ->method('postJsonAsync')
            ->with(
                'https://smstunnel.io/api/v1/sms/send',
                array('to' => '+447700900123', 'message' => 'Hello'),
                $this->callback(function ($headers) use (&$seen) {
                    $seen[] = $headers;

                    return count($headers) === 3
                        && $headers[0] === 'X-API-Key: a-key'
                        && $headers[1] === 'Accept: application/json'
                        && preg_match('/^Idempotency-Key: [0-9a-f]{32}$/', $headers[2]) === 1;
                })
            );

        $this->model->send('+447700900123', 'Hello');
        $this->model->send('+447700900123', 'Hello');

        $this->assertCount(2, $seen);
        $this->assertNotSame($seen[0][2], $seen[1][2], 'each text has its own key');
    }

    public function testSendNowSaysHowItWent()
    {
        $this->config(array('smstunnel_api_key' => 'a-key'));

        $answers = array(
            '{"success":true,"messageId":"m1","queued":true,"data":{"messageId":"m1"}}' => array(true, ''),
            '{"statusCode":401,"message":"Invalid or expired API key","error":"Unauthorized"}' => array(false, 'Invalid or expired API key'),
            '{"statusCode":400,"message":["to must be a phone number","message should not be empty"],"error":"Bad Request"}' => array(false, 'to must be a phone number message should not be empty'),
            '{"success":false}' => array(false, ''),
            '<html>503 Service Unavailable</html>' => array(false, ''),
            '' => array(false, ''),
        );

        foreach ($answers as $body => $expected) {
            $this->container['httpClient'] = $this
                ->getMockBuilder('\Kanboard\Core\Http\Client')
                ->setConstructorArgs(array($this->container))
                ->onlyMethods(array('postJson', 'postJsonAsync'))
                ->getMock();

            $this->container['httpClient']->expects($this->never())->method('postJsonAsync');
            $this->container['httpClient']->expects($this->once())->method('postJson')->willReturn($body);

            $this->assertSame($expected, $this->model->sendNow('+447700900123', 'Hello'), 'answer: '.$body);
        }
    }
}
