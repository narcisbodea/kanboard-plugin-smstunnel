<h3><i class="fa fa-mobile fa-fw"></i>SMSTunnel</h3>
<div class="panel">
    <?= $this->form->label(t('API key'), 'smstunnel_api_key') ?>
    <?= $this->form->password('smstunnel_api_key', $values, array(), array('autocomplete="new-password"')) ?>
    <p class="form-help"><?= t('The texts go out from your own Android phone, through your SMSTunnel account. Make the key in the SMSTunnel dashboard: Apps, then Add an app.') ?></p>

    <?= $this->form->hidden('smstunnel_user_texts', array('smstunnel_user_texts' => 0)) ?>
    <?= $this->form->checkbox('smstunnel_user_texts', t('Let each user get texts on their own phone number'), 1, isset($values['smstunnel_user_texts']) && $values['smstunnel_user_texts'] == 1) ?>
    <p class="form-help"><?= t('Each user then types a number in their profile, under Integrations. Without this, only a project can have a number.') ?></p>

    <?= $this->form->hidden('smstunnel_task_link', array('smstunnel_task_link' => 0)) ?>
    <?= $this->form->checkbox('smstunnel_task_link', t('Add the link of the task to each text'), 1, isset($values['smstunnel_task_link']) && $values['smstunnel_task_link'] == 1) ?>
    <p class="form-help"><?= t('Needs the application URL in the application settings. A link makes each text longer.') ?></p>

    <p class="form-help"><a href="https://github.com/narcisbodea/kanboard-plugin-smstunnel#setup" target="_blank" rel="noopener noreferrer"><?= t('Help on SMSTunnel integration') ?></a></p>

    <div class="form-actions">
        <input type="submit" value="<?= t('Save') ?>" class="btn btn-blue"/>
    </div>
</div>
