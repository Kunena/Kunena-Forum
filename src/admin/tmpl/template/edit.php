<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Administrator.Template
 * @subpackage      Templates
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

defined('_JEXEC') or die();

use Joomla\CMS\Form\FormHelper;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\WebAsset\WebAssetManager;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\Version\KunenaVersion;

HTMLHelper::_('bootstrap.framework');

/** @var WebAssetManager $wa */
$wa = $this->document->getWebAssetManager();
$wa->useScript('multiselect');
// The options which count only with another one (showon) are hidden without it.
$wa->useScript('showon');
?>

<div id="kunena" class="container-fluid">
    <div class="row">
        <div id="j-main-container" class="col-md-12" role="main">
            <div class="card card-block bg-faded p-2">
                <form action="<?php echo KunenaRoute::_('administrator/index.php?option=com_kunena&view=templates'); ?>"
                      method="post" id="adminForm"
                      name="adminForm">
                    <input type="hidden" name="task" value=""/>
                    <input type="hidden" name="templatename" value="<?php echo $this->escape($this->templatename); ?>">
                    <?php echo HTMLHelper::_('form.token'); ?>

                    <div class="container-fluid">
                        <div class="row">
                            <div class="col-md-12">
                                <h1 style="text-transform: capitalize;"><?php echo Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_TEMPLATE'); ?>
                                    : <?php echo $this->escape($this->details->name); ?></h1>
                                <div class="tabbable-panel">
                                    <div class="tabbable-line">
                                        <ul class="nav nav-tabs" id="myTab" role="tablist">
                                            <li class="nav-item" role="presentation">
                                                <button class="nav-link active" id="tab_info-tab" data-bs-toggle="tab"
                                                        data-bs-target="#tab_info" type="button" role="tab"
                                                        aria-controls="tab_info"
                                                        aria-selected="true"><?php echo Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_INFO'); ?></button>
                                            </li>
                                            <li class="nav-item" role="presentation">
                                                <button class="nav-link" id="tab_modifiedfiles-tab" data-bs-toggle="tab"
                                                        data-bs-target="#tab_modifiedfiles" type="button" role="tab"
                                                        aria-controls="tab_modifiedfiles"
                                                        aria-selected="false"><?php echo Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_MODIFIED_FILES'); ?></button>
                                            </li>
                                            <?php foreach ($this->form->getFieldsets() as $fieldset) :
                                                ?>
                                                <?php if ($fieldset->name != 'template') :
                                                    ?>
                                                <li class="nav-item" role="presentation">
                                                    <button class="nav-link"
                                                            id="tab_<?php echo strtolower($fieldset->name); ?>-tab"
                                                            data-bs-toggle="tab"
                                                            data-bs-target="#tab_<?php echo strtolower($fieldset->name); ?>"
                                                            type="button" role="tab"
                                                            aria-controls="tab_<?php echo strtolower($fieldset->name); ?>"
                                                            aria-selected="false"><?php echo Text::_($fieldset->name); ?></button>
                                                </li>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                        </ul>
                                        <div class="tab-content" id="myTabContent">
                                            <div class="tab-pane fade show active" id="tab_info" role="tabpanel"
                                                 aria-labelledby="tab_info-tab">
                                                <table class="table table-bordered table-striped">
                                                    <tr>
                                                        <td><?php echo Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_AUTHOR'); ?>
                                                            :
                                                        </td>
                                                        <td>
                                                            <strong><?php echo Text::_($this->details->author); ?></strong>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td><?php echo Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_VERSION'); ?>
                                                            :
                                                        </td>
                                                        <td><?php echo Text::_($this->details->version); ?></td>
                                                    </tr>
                                                    <tr>
                                                        <td><?php echo Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_DATE'); ?>
                                                            :
                                                        </td>
                                                        <td><?php echo Text::_($this->details->creationdate); ?></td>
                                                    </tr>
                                                    <tr>
                                                        <td><?php echo Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_DESCRIPTION'); ?>
                                                            :
                                                        </td>
                                                        <td><?php $path = KPATH_SITE . '/template/' . $this->templatename . '/assets/images/template_thumbnail.png';

                                                        if (is_file($path)) :
                                                            ?>
                                                                <div>
                                                                    <img loading=lazy
                                                                         src="<?php echo Uri::root(true); ?>/components/com_kunena/template/<?php echo $this->escape($this->templatename); ?>/assets/images/template_thumbnail.png"
                                                                         alt="<?php echo $this->escape($this->templatename); ?>"/>
                                                                </div>
                                                        <?php endif; ?>
                                                            <div><?php echo Text::_($this->details->description); ?></div>
                                                        </td>
                                                    </tr>
                                                </table>
                                            </div>

                                            <div class="tab-pane fade" id="tab_modifiedfiles" role="tabpanel"
                                                 aria-labelledby="tab_modifiedfiles-tab">
                                                <?php if ($this->modifiedFiles === null) : ?>
                                                    <p><?php echo Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_MODIFIED_FILES_NO_LIST'); ?></p>
                                                <?php elseif (!$this->modifiedFiles['modified'] && !$this->modifiedFiles['missing']) : ?>
                                                    <p><?php echo Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_MODIFIED_FILES_NONE'); ?></p>
                                                <?php else : ?>
                                                    <table class="table table-bordered table-striped">
                                                        <thead>
                                                            <tr>
                                                                <th scope="col"><?php echo Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_MODIFIED_FILES_FILE'); ?></th>
                                                                <th scope="col"><?php echo Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_MODIFIED_FILES_STATE'); ?></th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            <?php foreach ($this->modifiedFiles['modified'] as $file) : ?>
                                                                <tr>
                                                                    <td><?php echo $this->escape($file); ?></td>
                                                                    <td><?php echo Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_MODIFIED_FILES_MODIFIED'); ?></td>
                                                                </tr>
                                                            <?php endforeach; ?>
                                                            <?php foreach ($this->modifiedFiles['missing'] as $file) : ?>
                                                                <tr>
                                                                    <td><?php echo $this->escape($file); ?></td>
                                                                    <td><?php echo Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_MODIFIED_FILES_MISSING'); ?></td>
                                                                </tr>
                                                            <?php endforeach; ?>
                                                        </tbody>
                                                    </table>
                                                <?php endif; ?>
                                            </div>

                                            <?php foreach ($this->form->getFieldsets() as $fieldset) :
                                                ?>
                                                <?php if ($fieldset->name != 'template') :
                                                    ?>
                                                <div class="tab-pane fade show"
                                                     id="tab_<?php echo strtolower($fieldset->name); ?>"
                                                     role="tabpanel"
                                                     aria-labelledby="tab_<?php echo strtolower($fieldset->name); ?>-tab">
                                                    <table class="table table-bordered table-striped">
                                                        <?php foreach ($this->form->getFieldset($fieldset->name) as $field) :
                                                            ?>
                                                             <?php if ($field->hidden) : ?> 
                                                                 <tr style="display: none"> <td class="paramlist_key"><?php echo $field->label; ?></td> 
                                                                 <td class="paramlist_value"><?php echo $field->input; ?></td> <td class="paramlist_key"><?php echo $field->description; ?></td> 
                                                                 </tr> 
                                                             <?php else :
                                                                    ?> <tr<?php echo $field->showon ? ' data-showon=\'' . htmlspecialchars((string) json_encode(FormHelper::parseShowOnConditions($field->showon, $field->formControl, $field->group)), ENT_QUOTES, 'UTF-8') . '\'' : ''; ?>> <td style="width: 40%" class="paramlist_key"><?php echo $field->label; ?></td>
                                                                 <td class="paramlist_value"><?php echo $field->input; ?></td> <td class="paramlist_key"<?php echo $field->description ? ' id="' . $field->id . '-desc"' : ''; ?>><?php echo Text::_($field->description); ?></td> </tr>
                                                             <?php endif; ?>
                                                        <?php endforeach; ?>
                                                    </table>
                                                </div>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
            <div class="float-end small">
                <?php echo KunenaVersion::getLongVersionHTML(); ?>
            </div>
        </div>
    </div>
</div>
