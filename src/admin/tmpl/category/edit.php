<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Administrator.Template
 * @subpackage      Categories
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

/** @psalm-suppress ParadoxicalCondition create.php includes this file after checking _JEXEC itself. */
defined('_JEXEC') or die();

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\WebAsset\WebAssetManager;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryIcon;
use Kunena\Forum\Libraries\Language\KunenaMultilanguage;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\Version\KunenaVersion;

HTMLHelper::_('bootstrap.framework');

/** @var WebAssetManager $wa */
$wa = $this->document->getWebAssetManager();
$wa->useScript('core')
        ->useScript('multiselect');

Text::script('COM_KUNENA_CATEGORIES_ERROR_CHOOSE_ANOTHER_ALIAS');

// The check of the aliases, the same script as the form of a category in the forum.
$this->document->addScript(Uri::root() . 'media/kunena/core/js/category-edit.js');

// A double click on "Save" of a new category made two of them.
$this->document->addScript(Uri::root() . 'components/com_kunena/template/aurelia/assets/js/submitonce.js');
?>

<div id="kunena" class="container-fluid">
    <div class="row">
        <div id="j-main-container" class="col-md-12" role="main">
            <div class="card card-block bg-faded p-2">
                <form action="<?php echo KunenaRoute::_('administrator/index.php?option=com_kunena&view=category') ?>"
                      method="post" id="adminForm" enctype="multipart/form-data" data-kunena-submit-once
                      name="adminForm">
                    <input type="hidden" name="task" value=""/>
                    <input type="hidden" name="catid" value="<?php echo intval($this->category->id); ?>"/>
                    <?php echo HTMLHelper::_('form.token'); ?>

                    <article class="data-block">
                        <div class="data-container">
                            <div class="tabbable-panel">
                                <div class="tabbable-line">
                                    <ul class="nav nav-tabs" id="myTab" role="tablist">
                                        <li class="nav-item" role="presentation">
                                            <button class="nav-link active" id="tab-general-tab" data-bs-toggle="tab"
                                                    data-bs-target="#tab-general" type="button" role="tab"
                                                    aria-controls="tab-general"
                                                    aria-selected="true"><?php echo Text::_('COM_KUNENA_BASICSFORUMINFO'); ?></button>
                                        </li>
                                        <li class="nav-item" role="presentation">
                                            <button class="nav-link" id="tab-access-tab" data-bs-toggle="tab"
                                                    data-bs-target="#tab-access" type="button" role="tab"
                                                    aria-controls="tab-access"
                                                    aria-selected="true"><?php echo Text::_('COM_KUNENA_CATEGORY_PERMISSIONS'); ?></button>
                                        </li>
                                        <?php if (!$this->category->id || !$this->category->isSection()) :
                                            ?>
                                            <li class="nav-item" role="presentation">
                                                <button class="nav-link" id="tab-settings-tab" data-bs-toggle="tab"
                                                        data-bs-target="#tab-settings" type="button" role="tab"
                                                        aria-controls="tab-settings"
                                                        aria-selected="true"><?php echo Text::_('COM_KUNENA_ADVANCEDDESCINFO'); ?></button>
                                            </li>
                                        <?php endif; ?>
                                        <li class="nav-item" role="presentation">
                                            <button class="nav-link" id="tab-display-tab" data-bs-toggle="tab"
                                                    data-bs-target="#tab-display" type="button" role="tab"
                                                    aria-controls="tab-display"
                                                    aria-selected="true"><?php echo Text::_('COM_KUNENA_A_CATEGORY_CFG_TAB_DISPLAY'); ?></button>
                                        </li>
                                        <?php if (KunenaMultilanguage::hasLanguages()) : ?>
                                            <li class="nav-item" role="presentation">
                                                <button class="nav-link" id="tab-translations-tab" data-bs-toggle="tab"
                                                        data-bs-target="#tab-translations" type="button" role="tab"
                                                        aria-controls="tab-translations"
                                                        aria-selected="false"><?php echo Text::_('COM_KUNENA_CATEGORY_TRANSLATIONS'); ?></button>
                                            </li>
                                        <?php endif; ?>
                                        <?php if (!$this->category->id || !$this->category->isSection()) :
                                            ?>
                                            <li class="nav-item" role="presentation">
                                                <button class="nav-link" id="tab-mods-tab" data-bs-toggle="tab"
                                                        data-bs-target="#tab-mods" type="button" role="tab"
                                                        aria-controls="tab-mods"
                                                        aria-selected="true"><?php echo Text::_('COM_KUNENA_MODHEADER'); ?></button>
                                            </li>
                                        <?php endif; ?>
                                        <?php if ($this->category->id && !$this->category->isSection()) : ?>
                                            <li class="nav-item" role="presentation">
                                                <button class="nav-link" id="tab-subscribers-tab" data-bs-toggle="tab"
                                                        data-bs-target="#tab-subscribers" type="button" role="tab"
                                                        aria-controls="tab-subscribers"
                                                        aria-selected="false"><?php echo Text::sprintf('COM_KUNENA_CATEGORY_SUBSCRIBERS_TAB', \count($this->subscribers)); ?></button>
                                            </li>
                                        <?php endif; ?>
                                    </ul>
                                    <div class="tab-content" id="myTabContent">
                                        <div class="tab-pane fade show active" id="tab-general" role="tabpanel"
                                             aria-labelledby="tab-general-tab">
                                            <fieldset>
                                                <table class="table table-striped">
                                                    <tr>
                                                        <td><label for="parentid"><?php echo Text::_('COM_KUNENA_PARENT'); ?></label></td>
                                                        <td>
                                                            <?php echo $this->options ['categories']; ?>
                                                            <p><?php echo Text::_('COM_KUNENA_PARENTDESC'); ?></p>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td><label for="kcat-name"><?php echo Text::_('COM_KUNENA_NAMEADD'); ?></label></td>
                                                        <td>
                                                            <input id="kcat-name" class="inputbox form-control w-100" type="text" name="name"
                                                                       value="<?php echo $this->escape($this->category->name); ?>"/>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td><label for="jform_aliases"><?php echo Text::_('COM_KUNENA_A_CATEGORY_ALIAS'); ?></label></td>
                                                        <td>
                                                            <input class="inputbox form-control w-100" id="jform_aliases" type="text" name="alias"
                                                                   value="<?php echo $this->escape($this->category->alias); ?>"/>
                                                            <span id="aliasinfo"></span>
                                                            <?php
                                                            if ($this->options ['aliases']) :
                                                                ?>
                                                                <?php echo '<span id="aliascheck">' . $this->options ['aliases'] . '</span>'; ?>
                                                            <?php endif ?>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td><label for="published"><?php echo Text::_('COM_KUNENA_PUBLISHED'); ?></label>:</td>
                                                        <td><?php echo $this->options ['published']; ?></td>
                                                    </tr>
                                                    <?php if (KunenaMultilanguage::hasLanguages()) : ?>
                                                        <tr>
                                                            <td><label for="kcat-language"><?php echo Text::_('COM_KUNENA_CATEGORY_LANGUAGE'); ?></label></td>
                                                            <td>
                                                                <select id="kcat-language" name="language" class="form-select w-100">
                                                                    <option value="*"<?php echo ($this->category->language ?: '*') === '*' ? ' selected' : ''; ?>><?php echo Text::_('JALL'); ?></option>
                                                                    <?php foreach (KunenaMultilanguage::getLanguages() as $code => $title) : ?>
                                                                        <option value="<?php echo $this->escape($code); ?>"<?php echo $this->category->language === $code ? ' selected' : ''; ?>><?php echo $this->escape($title); ?></option>
                                                                    <?php endforeach; ?>
                                                                </select>
                                                                <p><?php echo Text::_('COM_KUNENA_CATEGORY_LANGUAGE_DESC'); ?></p>
                                                            </td>
                                                        </tr>
                                                    <?php endif; ?>
                                                    <tr>
                                                        <td><label for="kcat-icon"><?php echo Text::_('COM_KUNENA_ICON'); ?></label></td>
                                                        <td>
                                                            <input id="kcat-icon" class="inputbox form-control w-100" type="text" name="icon" maxlength="50"
                                                                       value="<?php echo $this->escape($this->category->icon); ?>"/>
                                                            <p><?php echo Text::_('COM_KUNENA_ICON_DESC'); ?></p>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td><label for="kcat-icon-image"><?php echo Text::_('COM_KUNENA_CATEGORY_ICON_IMAGE'); ?></label></td>
                                                        <td>
                                                            <?php $iconImage = $this->category->exists() ? KunenaCategoryIcon::getUrl((int) $this->category->id) : null; ?>
                                                            <?php if ($iconImage) : ?>
                                                                <p>
                                                                    <img src="<?php echo $this->escape($iconImage); ?>" alt="" style="max-width:64px;max-height:64px"/>
                                                                    <label class="ms-3">
                                                                        <input type="checkbox" name="icon_image_remove" value="1"/>
                                                                        <?php echo Text::_('COM_KUNENA_CATEGORY_ICON_IMAGE_REMOVE'); ?>
                                                                    </label>
                                                                </p>
                                                            <?php endif; ?>
                                                            <input id="kcat-icon-image" class="form-control w-100" type="file" name="icon_image" accept="image/png,image/jpeg,image/gif,image/webp"/>
                                                            <p><?php echo Text::sprintf('COM_KUNENA_CATEGORY_ICON_IMAGE_DESC', KunenaCategoryIcon::MAX_SIZE / 1024); ?></p>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td><label for="kcat-class-sfx"><?php echo Text::_('COM_KUNENA_CLASS_SFX'); ?></label></td>
                                                        <td>
                                                            <input id="kcat-class-sfx" class="inputbox form-control w-100" type="text"
                                                                       name="class_sfx"
                                                                       maxlength="20"
                                                                       value="<?php echo $this->escape($this->category->class_sfx); ?>"/>
                                                            <p><?php echo Text::_('COM_KUNENA_CLASS_SFXDESC'); ?></p>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td><label for="description"><?php echo Text::_('COM_KUNENA_DESCRIPTIONADD'); ?></label></td>
                                                        <td>
                                                            <textarea class="inputbox form-control w-100" rows="6"
                                                                      name="description"
                                                                      id="description"><?php echo $this->escape($this->category->description); ?></textarea>
                                                            <p><?php echo Text::_('COM_KUNENA_DESCRIPTIONADD_DESC'); ?></p>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td><label for="headerdesc"><?php echo Text::_('COM_KUNENA_HEADERADD'); ?></label></td>
                                                        <td>
                                                            <textarea class="inputbox form-control w-100" rows="6"
                                                                      name="headerdesc"
                                                                      id="headerdesc"><?php echo $this->escape($this->category->headerdesc); ?></textarea>
                                                            <p><?php echo Text::_('COM_KUNENA_HEADERADD_DESC'); ?></p>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td><label for="topictemplate"><?php echo Text::_('COM_KUNENA_CATEGORY_TOPIC_TEMPLATE'); ?></label></td>
                                                        <td>
                                                            <textarea class="inputbox form-control w-100" rows="6"
                                                                      name="topictemplate" id="topictemplate"><?php echo $this->escape($this->category->topictemplate); ?></textarea>
                                                            <p><?php echo Text::_('COM_KUNENA_CATEGORY_TOPIC_TEMPLATE_DESC'); ?></p>
                                                        </td>
                                                    </tr>
                                                </table>
                                            </fieldset>
                                        </div>

                                        <div class="tab-pane fade" id="tab-access" role="tabpanel"
                                             aria-labelledby="tab-access-tab">
                                            <fieldset>
                                                <table class="table table-striped">
                                                    <thead>
                                                    <tr>
                                                        <td><label for="accesstype"><?php echo Text::_('COM_KUNENA_A_ACCESSTYPE_TITLE'); ?></label></td>
                                                        <td><?php echo $this->options ['accesstypes']; ?></td>
                                                        <td><?php echo Text::_('COM_KUNENA_A_ACCESSTYPE_DESC'); ?></td>
                                                    </tr>
                                                    </thead>
                                                    <?php foreach ($this->options ['accesslists'] as $accesstype => $accesslist) {
                                                        foreach ($accesslist as $accessinput) :
                                                            ?>
                                                            <tr class="kaccess kaccess-<?php echo $accesstype ?>"
                                                                style="<?php echo $this->category->accesstype != $accesstype ? 'display:none' : '' ?>">
                                                                <?php // The lists come from the access plugins: the id is the one which the list has. ?>
                                                                <td><?php echo preg_match('/<select[^>]* id="([^"]+)"/', $accessinput['input'], $field) ? '<label for="' . $field[1] . '">' . $accessinput['title'] . '</label>' : $accessinput['title'] ?></td>
                                                                <td><?php echo $accessinput['input'] ?></td>
                                                                <td><?php echo $accessinput['desc'] ?></td>
                                                            </tr>
                                                        <?php endforeach;
                                                    } ?>
                                                </table>
                                            </fieldset>
                                        </div>

                                        <?php if (!$this->category->id || !$this->category->isSection()) :
                                            ?>
                                            <div class="tab-pane fade" id="tab-settings" role="tabpanel"
                                                 aria-labelledby="tab-settings-tab">
                                                <fieldset>
                                                    <table class="table table-striped">
                                                        <tr>
                                                            <td><label for="locked"><?php echo Text::_('COM_KUNENA_LOCKED1'); ?></label></td>
                                                            <td><?php echo $this->options ['forumLocked']; ?></td>
                                                            <td><?php echo Text::_('COM_KUNENA_LOCKEDDESC'); ?></td>
                                                        </tr>
                                                        <tr>
                                                            <td><label for="review"><?php echo Text::_('COM_KUNENA_REV'); ?></label></td>
                                                            <td><?php echo $this->options ['forumReview']; ?></td>
                                                            <td><?php echo Text::_('COM_KUNENA_REVDESC'); ?></td>
                                                        </tr>
                                                        <tr>
                                                            <td><label for="allowAnonymous"><?php echo Text::_('COM_KUNENA_CATEGORY_ANONYMOUS_ALLOW'); ?></label>
                                                                :
                                                            </td>
                                                            <td><?php echo $this->options ['allowAnonymous']; ?></td>
                                                            <td><?php echo Text::_('COM_KUNENA_CATEGORY_ANONYMOUS_ALLOW_DESC'); ?></td>
                                                        </tr>
                                                        <tr>
                                                            <td><label for="postAnonymous"><?php echo Text::_('COM_KUNENA_CATEGORY_ANONYMOUS_DEFAULT'); ?></label>
                                                                :
                                                            </td>
                                                            <td><?php echo $this->options ['postAnonymous']; ?></td>
                                                            <td><?php echo Text::_('COM_KUNENA_CATEGORY_ANONYMOUS_DEFAULT_DESC'); ?></td>
                                                        </tr>
                                                        <tr>
                                                            <td><label for="allowPolls"><?php echo Text::_('COM_KUNENA_A_POLL_CATEGORIES_ALLOWED'); ?></label>
                                                                :
                                                            </td>
                                                            <td><?php echo $this->options ['allowPolls']; ?></td>
                                                            <td><?php echo Text::_('COM_KUNENA_A_POLL_CATEGORIES_ALLOWED_DESC'); ?></td>
                                                        </tr>
                                                        <tr>
                                                            <td><label for="channels"><?php echo Text::_('COM_KUNENA_CATEGORY_CHANNELS'); ?></label>:
                                                            </td>
                                                            <td><input type="hidden" name="channels[]" value="" /><?php echo $this->options ['channels']; ?></td>
                                                            <td><?php echo Text::_('COM_KUNENA_CATEGORY_CHANNELS_DESC'); ?></td>
                                                        </tr>
                                                        <tr>
                                                            <td><label for="topicOrdering"><?php echo Text::_('COM_KUNENA_CATEGORY_TOPIC_ORDERING'); ?></label>
                                                                :
                                                            </td>
                                                            <td><?php echo $this->options ['topicOrdering']; ?></td>
                                                            <td><?php echo Text::_('COM_KUNENA_CATEGORY_TOPIC_ORDERING_DESC'); ?></td>
                                                        </tr>
                                                        <tr>
                                                            <td><label for="iconset"><?php echo Text::_('COM_KUNENA_A_CATEGORY_TOPICICONSET'); ?></label>
                                                                :
                                                            </td>
                                                            <td><?php echo $this->options ['categoryIconset']; ?></td>
                                                            <td><?php echo Text::_('COM_KUNENA_A_POLL_CATEGORY_TOPICICONSET_DESC'); ?></td>
                                                        </tr>
                                                        <tr>
                                                            <td><label for="kcat-teaser"><?php echo Text::_('COM_KUNENA_CATEGORY_TEASER'); ?></label>
                                                                :
                                                            </td>
                                                            <td>
                                                                <select id="kcat-teaser" class="form-select" name="params[teaser]">
                                                                    <?php $teaser = (string) $this->category->params->get('teaser', ''); ?>
                                                                    <option value=""<?php echo $teaser === '' ? ' selected="selected"' : ''; ?>><?php echo Text::_('COM_KUNENA_CATEGORY_TEASER_GLOBAL'); ?></option>
                                                                    <option value="1"<?php echo $teaser === '1' ? ' selected="selected"' : ''; ?>><?php echo Text::_('COM_KUNENA_CATEGORY_TEASER_HIDE'); ?></option>
                                                                    <option value="0"<?php echo $teaser === '0' ? ' selected="selected"' : ''; ?>><?php echo Text::_('COM_KUNENA_CATEGORY_TEASER_SHOW'); ?></option>
                                                                </select>
                                                            </td>
                                                            <td><?php echo Text::_('COM_KUNENA_CATEGORY_TEASER_DESC'); ?></td>
                                                        </tr>
                                                        <tr>
                                                            <td><label for="kcat-own-topics-only"><?php echo Text::_('COM_KUNENA_CATEGORY_OWN_TOPICS_ONLY'); ?></label>
                                                                :
                                                            </td>
                                                            <td>
                                                                <select id="kcat-own-topics-only" class="form-select" name="params[ownTopicsOnly]">
                                                                    <option value="0"><?php echo Text::_('JNO'); ?></option>
                                                                    <option value="1"<?php echo $this->category->params->get('ownTopicsOnly') ? ' selected="selected"' : ''; ?>><?php echo Text::_('JYES'); ?></option>
                                                                </select>
                                                            </td>
                                                            <td><?php echo Text::_('COM_KUNENA_CATEGORY_OWN_TOPICS_ONLY_DESC'); ?></td>
                                                        </tr>
                                                        <tr>
                                                            <td><label for="kcat-inactive-lock-days"><?php echo Text::_('COM_KUNENA_CATEGORY_INACTIVE_LOCK_DAYS'); ?></label>
                                                                :
                                                            </td>
                                                            <td>
                                                                <input id="kcat-inactive-lock-days" class="form-control" type="number" min="0" step="1" name="params[inactiveLockDays]"
                                                                       value="<?php echo $this->escape((string) $this->category->params->get('inactiveLockDays', '')); ?>"/>
                                                            </td>
                                                            <td><?php echo Text::_('COM_KUNENA_CATEGORY_INACTIVE_LOCK_DAYS_DESC'); ?></td>
                                                        </tr>
                                                        <tr>
                                                            <td><label for="allowRatings"><?php echo Text::_('COM_KUNENA_RATING_CATEGORIES_ALLOWED'); ?></label>
                                                                :
                                                            </td>
                                                            <td><?php echo $this->options ['allowRatings']; ?></td>
                                                            <td><?php echo Text::_('COM_KUNENA_RATING_CATEGORIES_ALLOWED_DESC'); ?></td>
                                                        </tr>
                                                    </table>
                                                </fieldset>
                                            </div>
                                        <?php endif; ?>
                                        <div class="tab-pane fade" id="tab-display" role="tabpanel"
                                             aria-labelledby="tab-display-tab">
                                            <fieldset>
                                                <legend><?php echo Text::_('COM_KUNENA_A_CATEGORY_CFG_DISPLAY_INDEX_LEGEND'); ?></legend>
                                                <table class="table table-striped">
                                                    <tr>
                                                        <td><label for="paramsdisplayindexparent"><?php echo Text::_('COM_KUNENA_A_CATEGORY_CFG_DISPLAY_PARENT'); ?></label></td>
                                                        <td class="w-25"><?php echo $this->options ['display_parent']; ?></td>
                                                        <td><?php echo Text::_('COM_KUNENA_A_CATEGORY_CFG_DISPLAY_PARENT_DESC'); ?></td>
                                                    </tr>
                                                    <tr>
                                                        <td><label for="paramsdisplayindexchildren"><?php echo Text::_('COM_KUNENA_A_CATEGORY_CFG_DISPLAY_CHILDREN'); ?></label></td>
                                                        <td class="w-25"><?php echo $this->options ['display_children']; ?></td>
                                                        <td><?php echo Text::_('COM_KUNENA_A_CATEGORY_CFG_DISPLAY_CHILDREN_DESC'); ?></td>
                                                    </tr>
                                                </table>
                                            </fieldset>
                                        </div>
                                        <?php if (KunenaMultilanguage::hasLanguages()) :
                                            $translations = $this->getModel()->getAdminTranslations();
                                            ?>
                                            <div class="tab-pane fade" id="tab-translations" role="tabpanel"
                                                 aria-labelledby="tab-translations-tab">
                                                <p class="text-muted"><?php echo Text::_('COM_KUNENA_CATEGORY_TRANSLATIONS_DESC'); ?></p>
                                                <?php foreach (KunenaMultilanguage::getLanguages() as $code => $title) :
                                                    $row = $translations[$code] ?? null;
                                                    ?>
                                                    <fieldset class="mb-4">
                                                        <legend class="fs-6 fw-semibold"><?php echo $this->escape($title); ?> <small class="text-muted">(<?php echo $this->escape($code); ?>)</small></legend>
                                                        <table class="table table-striped">
                                                            <tr>
                                                                <td class="w-25"><label for="kcat-<?php echo $this->escape($code); ?>-name"><?php echo Text::_('COM_KUNENA_NAMEADD'); ?></label></td>
                                                                <td><input id="kcat-<?php echo $this->escape($code); ?>-name" class="inputbox form-control w-100" type="text" name="translations[<?php echo $this->escape($code); ?>][name]"
                                                                           value="<?php echo $this->escape($row->name ?? ''); ?>"/></td>
                                                            </tr>
                                                            <tr>
                                                                <td><label for="kcat-<?php echo $this->escape($code); ?>-description"><?php echo Text::_('COM_KUNENA_DESCRIPTIONADD'); ?></label></td>
                                                                <td><textarea id="kcat-<?php echo $this->escape($code); ?>-description" class="inputbox form-control w-100" rows="4"
                                                                              name="translations[<?php echo $this->escape($code); ?>][description]"><?php echo $this->escape($row->description ?? ''); ?></textarea></td>
                                                            </tr>
                                                            <tr>
                                                                <td><label for="kcat-<?php echo $this->escape($code); ?>-headerdesc"><?php echo Text::_('COM_KUNENA_HEADERADD'); ?></label></td>
                                                                <td><textarea id="kcat-<?php echo $this->escape($code); ?>-headerdesc" class="inputbox form-control w-100" rows="4"
                                                                              name="translations[<?php echo $this->escape($code); ?>][headerdesc]"><?php echo $this->escape($row->headerdesc ?? ''); ?></textarea></td>
                                                            </tr>
                                                        </table>
                                                    </fieldset>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>
                                        <?php if (!$this->category->id || !$this->category->isSection()) :
                                            ?>
                                            <div class="tab-pane fade" id="tab-mods" role="tabpanel"
                                                 aria-labelledby="tab-mods-tab">
                                                <fieldset>
                                                    <table class="table table-striped">
                                                        <tr>
                                                            <td><label for="moderatorGroups"><?php echo Text::_('COM_KUNENA_CATEGORY_MODERATOR_GROUPS'); ?></label>
                                                                :
                                                            </td>
                                                            <td>
                                                                <input type="hidden" name="params[moderatorGroups][]" value=""/>
                                                                <?php echo HTMLHelper::_(
                                                                    'access.usergroup',
                                                                    'params[moderatorGroups][]',
                                                                    $this->category->id ? (array) $this->category->params->get('moderatorGroups', []) : [],
                                                                    'multiple="multiple" class="form-select" size="10"',
                                                                    false,
                                                                    'moderatorGroups'
                                                                ); ?>
                                                            </td>
                                                            <td><?php echo Text::_('COM_KUNENA_CATEGORY_MODERATOR_GROUPS_DESC'); ?></td>
                                                        </tr>
                                                    </table>
                                                </fieldset>
                                                <fieldset>
                                                    <legend><?php echo Text::_('COM_KUNENA_MODSASSIGNED'); ?></legend>

                                                    <table class="table table-bordered table-striped">
                                                        <thead>
                                                        <tr>
                                                            <th><?php echo Text::_('COM_KUNENA_USERNAME'); ?></th>
                                                            <th><?php echo Text::_('COM_KUNENA_USRL_REALNAME'); ?></th>
                                                            <th class="col-md-1"><?php echo Text::_('JGRID_HEADING_ID'); ?></th>
                                                        </tr>
                                                        </thead>

                                                        <tbody>
                                                        <?php $i = 0;

                                                        if (empty($this->moderators)) :
                                                            ?>
                                                            <tr>
                                                                <td colspan="5" class="text-center"><?php echo Text::_('COM_KUNENA_NOMODS') ?></td>
                                                            </tr>
                                                        <?php else :
                                                            foreach ($this->moderators as $ml) :
                                                                ?>
                                                                <tr>
                                                                    <td><?php echo $this->escape($ml->username); ?></td>
                                                                    <td><?php echo $this->escape($ml->name); ?></td>
                                                                    <td><?php echo $this->escape($ml->userid); ?></td>
                                                                </tr>
                                                            <?php endforeach;
                                                        endif; ?>
                                                        </tbody>
                                                    </table>
                                                </fieldset>
                                            </div>
                                        <?php endif; ?>
                                        <?php if ($this->category->id && !$this->category->isSection()) : ?>
                                            <div class="tab-pane fade" id="tab-subscribers" role="tabpanel"
                                                 aria-labelledby="tab-subscribers-tab">
                                                <fieldset>
                                                    <legend><?php echo Text::_('COM_KUNENA_CATEGORY_SUBSCRIBERS'); ?></legend>
                                                    <?php if (empty($this->subscribers)) : ?>
                                                        <p><?php echo Text::_('COM_KUNENA_CATEGORY_NO_SUBSCRIBERS'); ?></p>
                                                    <?php else : ?>
                                                        <table class="table table-bordered table-striped">
                                                            <thead>
                                                            <tr>
                                                                <th><?php echo Text::_('COM_KUNENA_USERNAME'); ?></th>
                                                                <th><?php echo Text::_('COM_KUNENA_USRL_REALNAME'); ?></th>
                                                                <th class="col-md-1"><?php echo Text::_('JGRID_HEADING_ID'); ?></th>
                                                            </tr>
                                                            </thead>
                                                            <tbody>
                                                            <?php foreach ($this->subscribers as $subscriber) : ?>
                                                                <tr>
                                                                    <td><?php echo $this->escape($subscriber->username); ?></td>
                                                                    <td><?php echo $this->escape($subscriber->name); ?></td>
                                                                    <td><?php echo $this->escape($subscriber->userid); ?></td>
                                                                </tr>
                                                            <?php endforeach; ?>
                                                            </tbody>
                                                        </table>
                                                    <?php endif; ?>
                                                </fieldset>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </article>
                </form>
                <div class="clearfix"></div>
            </div>
        </div>
    </div>
    <div class="float-end small">
        <?php echo KunenaVersion::getLongVersionHTML(); ?>
    </div>
</div>
