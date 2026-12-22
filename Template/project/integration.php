<?php
$smstunnel_choices = $this->app->smsTunnelModel->getChoices($values);
$smstunnel_number = isset($values['smstunnel_number']) ? trim((string) $values['smstunnel_number']) : '';
$smstunnel_valid = $this->app->smsTunnelModel->normalizeNumber($smstunnel_number) !== '';
$smstunnel_labels = array(
    'created'  => t('A task is created'),
    'assigned' => t('A task gets another assignee'),
    'moved'    => t('A task moves to another column'),
    'closed'   => t('A task is closed or opened again'),
    'comment'  => t('Someone comments on a task'),
    'other'    => t('Anything else changes (subtasks, files, links, other updates)'),
);
?>
<h3><i class="fa fa-mobile fa-fw"></i>SMSTunnel</h3>
<?php if (! $this->app->smsTunnelModel->projectAllowed($project)): ?>
<div class="panel">
    <p class="alert"><?= t('A personal project can have a number only when an administrator lets each user get texts on their own phone number.') ?></p>
</div>
<?php else: ?>
<div class="panel">
    <?php if (! $this->app->smsTunnelModel->hasKey()): ?>
        <p class="alert"><?= t('The SMSTunnel API key is not set yet. An administrator sets it in Settings, under Integrations.') ?></p>
    <?php endif ?>

    <?= $this->form->label(t('Phone number'), 'smstunnel_number') ?>
    <?= $this->form->text('smstunnel_number', $values, array(), array('placeholder="+447700900123"', 'maxlength="24"')) ?>
    <?php if ($smstunnel_number !== '' && ! $smstunnel_valid): ?>
        <p class="form-errors"><?= t('This number cannot get texts. Write it with + and the country code.') ?></p>
    <?php else: ?>
        <p class="form-help"><?= t('Write it with + and the country code.') ?></p>
    <?php endif ?>

    <h4><?= t('Text this number when:') ?></h4>
    <?php foreach ($smstunnel_labels as $smstunnel_group => $smstunnel_label): ?>
        <?= $this->form->hidden('smstunnel_ev_'.$smstunnel_group, array('smstunnel_ev_'.$smstunnel_group => 0)) ?>
        <?= $this->form->checkbox('smstunnel_ev_'.$smstunnel_group, $smstunnel_label, 1, $smstunnel_choices[$smstunnel_group]) ?>
    <?php endforeach ?>

    <p class="form-help margin-top">
        <?= t('Texts are sent only while SMSTunnel is ticked in the notifications of this project.') ?>
        <?= $this->url->link(t('Notifications'), 'ProjectViewController', 'notifications', array('project_id' => $project['id'])) ?>
    </p>

    <div class="form-actions">
        <input type="submit" value="<?= t('Save') ?>" class="btn btn-blue"/>
        <?php if ($smstunnel_valid): ?>
            <?= $this->url->link(t('Send a test text'), 'SmsTunnelController', 'testProject', array('plugin' => 'SMSTunnel', 'project_id' => $project['id']), true, 'btn') ?>
        <?php endif ?>
    </div>
</div>
<?php endif ?>
