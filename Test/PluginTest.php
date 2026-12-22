<?php

namespace KanboardTests\units;

require_once 'tests/units/Base.php';

use Kanboard\Model\ConfigModel;
use Kanboard\Plugin\SMSTunnel\Model\SmsTunnelModel;
use Kanboard\Plugin\SMSTunnel\Plugin;

class PluginTest extends Base
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->container['smsTunnelModel'] = new SmsTunnelModel($this->container);
    }

    public function testPlugin()
    {
        $plugin = new Plugin($this->container);
        $this->assertSame(null, $plugin->initialize());
        $this->assertSame(null, $plugin->onStartup());
        $this->assertSame('SMSTunnel', $plugin->getPluginName());
        $this->assertNotEmpty($plugin->getPluginDescription());
        $this->assertNotEmpty($plugin->getPluginAuthor());
        $this->assertNotEmpty($plugin->getPluginVersion());
        $this->assertNotEmpty($plugin->getPluginHomepage());
        $this->assertSame('>=1.2.20', $plugin->getCompatibleVersion());
        $this->assertSame(array('Plugin\SMSTunnel\Model' => array('SmsTunnelModel')), $plugin->getClasses());
    }

    public function testOnlyTheProjectTypeIsThereAtFirst()
    {
        $plugin = new Plugin($this->container);
        $plugin->initialize();

        $this->assertArrayHasKey('smstunnel', $this->container['projectNotificationTypeModel']->getTypes());
        $this->assertArrayNotHasKey('smstunnel', $this->container['userNotificationTypeModel']->getTypes());
    }

    public function testTheUserTypeComesWithTheAdministratorsSwitch()
    {
        $configModel = new ConfigModel($this->container);
        $this->assertTrue($configModel->save(array('smstunnel_user_texts' => 1)));
        $this->container['memoryCache']->flush();

        $plugin = new Plugin($this->container);
        $plugin->initialize();

        $this->assertArrayHasKey('smstunnel', $this->container['projectNotificationTypeModel']->getTypes());
        $this->assertArrayHasKey('smstunnel', $this->container['userNotificationTypeModel']->getTypes());
    }
}
