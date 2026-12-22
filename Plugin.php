<?php

namespace Kanboard\Plugin\SMSTunnel;

use Kanboard\Core\Plugin\Base;
use Kanboard\Core\Security\Role;
use Kanboard\Core\Translator;

/**
 * SMSTunnel Plugin
 *
 * Kanboard notifications as text messages (SMS), sent from your own Android phone through SMSTunnel.
 *
 * @package  smstunnel
 * @author   NARBOWEB SRL
 */
class Plugin extends Base
{
    const NOTIFICATION_CLASS = '\Kanboard\Plugin\SMSTunnel\Notification\SmsTunnel';

    public function initialize()
    {
        $this->template->hook->attach('template:config:integrations', 'SMSTunnel:config/integration');
        $this->template->hook->attach('template:project:integrations', 'SMSTunnel:project/integration');
        $this->projectNotificationTypeModel->setType('smstunnel', 'SMSTunnel', self::NOTIFICATION_CLASS);

        // Only a project manager can send the project's test text.
        $this->projectAccessMap->add('SmsTunnelController', 'testProject', Role::PROJECT_MANAGER);

        // Texts to each user's own number are off until an administrator turns them on.
        if ($this->smsTunnelModel->usersAllowed()) {
            $container = $this->container;

            $this->template->hook->attachCallable('template:user:integrations', 'SMSTunnel:user/integration', function () use ($container) {
                return array(
                    'user_id' => $container['request']->getIntegerParam('user_id', $container['userSession']->getId()),
                );
            });

            $this->userNotificationTypeModel->setType('smstunnel', 'SMSTunnel', self::NOTIFICATION_CLASS);
        }
    }

    public function onStartup()
    {
        Translator::load($this->languageModel->getCurrentLanguage(), __DIR__.'/Locale');
    }

    public function getClasses()
    {
        return array(
            'Plugin\SMSTunnel\Model' => array(
                'SmsTunnelModel',
            ),
        );
    }

    public function getPluginDescription()
    {
        return t('Get Kanboard notifications as text messages (SMS), sent from your own Android phone through SMSTunnel.');
    }

    public function getPluginAuthor()
    {
        return 'NARBOWEB SRL';
    }

    public function getPluginVersion()
    {
        return '1.0.0';
    }

    public function getPluginHomepage()
    {
        return 'https://github.com/narcisbodea/kanboard-plugin-smstunnel';
    }

    public function getCompatibleVersion()
    {
        return '>=1.2.20';
    }
}
