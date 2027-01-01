<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Administrator.Template
 * @subpackage      Ranks
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

defined('_JEXEC') or die();

use Joomla\CMS\Helper\UserGroupsHelper;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\WebAsset\WebAssetManager;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\User\KunenaRankGroups;
use Kunena\Forum\Libraries\Version\KunenaVersion;

$iconPath = json_encode(Uri::root(true) . '/');
$this->document->addScriptDeclaration(
    "document.addEventListener('DOMContentLoaded', function () {
	// The image which is chosen in the list.
	var list = document.getElementById('rankImage');
	var image = document.getElementById('krank-image');
	var show = function () {
		image.src = {$iconPath} + list.value;
	};

	if (!list || !image) {
		return;
	}

	list.addEventListener('change', show);

	// A new one has no image yet: the first of the list is chosen.
	if (!image.getAttribute('src')) {
		show();
	}
});"
);

/** @var WebAssetManager $wa */
$wa = $this->document->getWebAssetManager();
$wa->useScript('multiselect');

// A double click on "Save" of a new rank made two of them.
$this->document->addScript(Uri::root() . 'components/com_kunena/template/aurelia/assets/js/submitonce.js');
?>

<div id="kunena" class="container-fluid">
    <div class="row">
        <div id="j-main-container" class="col-md-12" role="main">
            <form action="<?php echo KunenaRoute::_('administrator/index.php?option=com_kunena') ?>" method="post"
                  id="adminForm" name="adminForm" data-kunena-submit-once>
                <input type="hidden" name="view" value="ranks"/>
                <input type="hidden" name="task" value="rank.save"/>
                <?php if ($this->state->get('item.id')) :
                    ?><input type="hidden" name="rankid"
                             value="<?php echo $this->state->get('item.id') ?>" /><?php
                endif; ?>
                <?php echo HTMLHelper::_('form.token'); ?>

                <fieldset>
                    <legend><?php echo !$this->state->get('item.id') ? Text::_('COM_KUNENA_NEW_RANK') : Text::_('COM_KUNENA_RANKS_EDIT'); ?></legend>
                    <table class="table table-bordered table-striped">

                        <tr>
                            <td style="width: 20%">
                                <label for="krank-title"><?php echo Text::_('COM_KUNENA_RANKS'); ?></label>
                            </td>
                            <td style="width: 80%">
                                <input id="krank-title" class="form-control" type="text" name="rankTitle" maxlength="255"
                                           value="<?php echo $this->escape((string) ($this->rankSelected->rankTitle ?? '')) ?>"/>
                            </td>
                        </tr>
                        <tr>
                            <td>
                                <label for="rankImage"><?php echo Text::_('COM_KUNENA_RANKSIMAGE'); ?></label>
                            </td>
                            <td>
                                <?php echo $this->listRanks; ?>
                                <?php
                                if (!$this->state->get('item.id')) :
                                    ?>
                                    <img loading=lazy id="krank-image" src=""
                                         alt="<?php echo $this->escape(Text::_((string) ($this->rankSelected->rankTitle ?? ''))) ?>"/>
                                <?php else :
                                    ?>
                                    <img loading=lazy id="krank-image"
                                         src="<?php echo $this->escape(KunenaFactory::getTemplate()->getRankPath($this->rankSelected->rankImage ?? '', true)); ?>"
                                         alt="<?php echo $this->escape(Text::_((string) ($this->rankSelected->rankTitle ?? 'rank'))) ?>"/>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <tr>
                            <td>
                                <label for="krank-min"><?php echo Text::_('COM_KUNENA_RANKSMIN'); ?></label>
                            </td>
                            <td>
                                <input id="krank-min" class="form-control" type="text" name="rankMin"
                                           value="<?php echo $this->escape((string) ($this->rankSelected->rankMin ?? '1')) ?>"/>
                            </td>
                        </tr>
                        <tr>
                            <td>
                                <label for="krank-group"><?php echo Text::_('COM_KUNENA_RANKS_USERGROUP'); ?></label>
                            </td>
                            <td>
                                <?php $rankGroup = isset($this->rankSelected->rankGroup) ? (int) $this->rankSelected->rankGroup : (isset($this->rankSelected->rankId) ? KunenaRankGroups::getGroup((int) $this->rankSelected->rankId) : 0); ?>
                                <select id="krank-group" class="form-select" name="rankGroup">
                                    <option value="0"><?php echo Text::_('COM_KUNENA_RANKS_USERGROUP_NONE'); ?></option>
                                    <?php foreach (UserGroupsHelper::getInstance()->getAll() as $group) : ?>
                                        <option value="<?php echo (int) $group->id; ?>"<?php echo $rankGroup === (int) $group->id ? ' selected' : ''; ?>>
                                            <?php echo str_repeat('- ', (int) $group->level) . $this->escape($group->title); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="form-text"><?php echo Text::_('COM_KUNENA_RANKS_USERGROUP_DESC'); ?></div>
                            </td>
                        </tr>
                        <tr>
                            <td>
                                <label for="krank-special"><?php echo Text::_('COM_KUNENA_RANKS_SPECIAL'); ?></label>
                            </td>
                            <td>
                                <input id="krank-special"
                                       type="checkbox" <?php echo isset($this->rankSelected) && $this->rankSelected->rankSpecial ? 'checked="checked"' : '' ?>
                                       name="rankSpecial" value="1"/>
                            </td>
                        </tr>
                    </table>
                </fieldset>
            </form>
        </div>
    </div>
    <div class="float-end small">
        <?php echo KunenaVersion::getLongVersionHTML(); ?>
    </div>
</div>
