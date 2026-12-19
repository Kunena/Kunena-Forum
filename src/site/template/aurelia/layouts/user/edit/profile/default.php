<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Template.Aurelia
 * @subpackage      Layout.User
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site;

\defined('_JEXEC') or die();

use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Kunena\Forum\Libraries\Date\KunenaDate;
use Kunena\Forum\Libraries\Template\KunenaTemplate;

$this->addScript('assets/js/profile.js');

$template = KunenaTemplate::getInstance();
?>
<h2 class="h3">
    <?php echo $this->headerText; ?>
</h2>

<table class="table table-bordered table-striped table-hover" role="presentation">
    <tbody>
        <?php if ($this->config->personal) : ?>
            <tr>
                <td class="col-md-3">
                    <label for="personalText">
                        <?php echo Text::_('COM_KUNENA_MYPROFILE_PERSONALTEXT'); ?>
                    </label>
                </td>
                <td>
                    <input class="form-control hasTooltip" id="personalText" type="text"
                        maxlength="<?php echo (int) $template->params->get('maxPersonalText', '50'); ?>"
                        name="personalText" value="<?php echo $this->escape($this->profile->personalText); ?>"
                        data-bs-toggle="tooltip" title="<?php echo Text::_('COM_KUNENA_MYPROFILE_PERSONALTEXT_DESC') ?>" />
                </td>
            </tr>
        <?php endif; ?>
        <tr>
            <td>
                <label for="birthdate-input">
                    <?php echo Text::_('COM_KUNENA_MYPROFILE_BIRTHDATE'); ?>
                </label>
            </td>
            <td>
                <div id="birthdate">
                    <?php // The date field of the browser: its calendar, in the format of the language of the user; it sends yyyy-mm-dd. ?>
                    <input class="form-control" type="date" id="birthdate-input" name="birthdate"
                        max="<?php echo date('Y-m-d'); ?>"
                        value="<?php echo $this->escape(KunenaDate::toPicker((string) $this->profile->birthdate, 'yyyy-mm-dd')); ?>">
                </div>
            </td>
        </tr>
        <tr>
            <td>
                <label for="location">
                    <?php echo Text::_('COM_KUNENA_MYPROFILE_LOCATION'); ?>
                </label>
            </td>
            <td>
                <input id="location" type="text" name="location" class="form-control hasTooltip"
                    value="<?php echo $this->escape($this->profile->location); ?>"
                    data-bs-toggle="tooltip" title="<?php echo Text::_('COM_KUNENA_MYPROFILE_LOCATION_DESC') ?>" />
            </td>
        </tr>
        <tr>
            <td>
                <label for="gender">
                    <?php echo Text::_('COM_KUNENA_MYPROFILE_GENDER'); ?>
                </label>
            </td>
            <td>
                <?php
                // Make the select list for the view type
                $gender[] = HTMLHelper::_('select.option', 0, Text::_('COM_KUNENA_MYPROFILE_GENDER_UNKNOWN'));
                $gender[] = HTMLHelper::_('select.option', 1, Text::_('COM_KUNENA_MYPROFILE_GENDER_MALE'));
                $gender[] = HTMLHelper::_('select.option', 2, Text::_('COM_KUNENA_MYPROFILE_GENDER_FEMALE'));

                // Build the html select list
                echo HTMLHelper::_(
                    'select.genericlist',
                    $gender,
                    'gender',
                    'class="inputbox form-select hasTooltip" data-bs-toggle="tooltip" title="' . Text::_('COM_KUNENA_MYPROFILE_GENDER') . '" size="1"',
                    'value',
                    'text',
                    $this->escape($this->profile->gender),
                    'gender'
                );
                ?>
            </td>
        </tr>
        <tr>
            <td>
                <label for="social-site">
                    <?php echo Text::_('COM_KUNENA_MYPROFILE_WEBSITE_NAME'); ?>
                </label>
            </td>
            <td>
                <span class="hasTooltip" data-bs-toggle="tooltip" title="<?php echo Text::_('COM_KUNENA_MYPROFILE_WEBSITE_NAME')
                                                                                . '::' . Text::_('COM_KUNENA_MYPROFILE_WEBSITE_NAME_DESC'); ?>">
                    <input id="social-site" type="text" maxlength="25" name="websitename" class="form-control"
                        value="<?php echo $this->escape($this->profile->websitename); ?>" />
                </span>
            </td>
        </tr>
        <tr>
            <td>
                <label for="social-url">
                    <?php echo Text::_('COM_KUNENA_MYPROFILE_WEBSITE_URL'); ?>
                </label>
            </td>
            <td>
                <span class="hasTooltip"
                    data-bs-toggle="tooltip" title="<?php echo Text::_('COM_KUNENA_MYPROFILE_WEBSITE_URL') . '::' . Text::_('COM_KUNENA_MYPROFILE_WEBSITE_URL_DESC'); ?>">
                    <input id="social-url" type="url" name="websiteurl" class="form-control"
                        value="<?php echo $this->escape($this->profile->getWebsiteURL()); ?>" />
                </span>
            </td>
        </tr>

        <?php foreach ($this->socials as $key => $social) : ?>
            <?php
            // A website which the admin switched off is not shown.
            if (!$this->socials->isEnabled($key)) {
                continue;
            }
            ?>
            <tr>
                <td class="col-md-3">
                    <label for="social<?php echo $key; ?>">
                        <?php echo Text::_($social->title); ?>
                    </label>
                </td>
                <td>
                    <input class="form-control hasTooltip" id="social<?php echo $key; ?>" type="text"
                        maxlength="100"
                        name="social<?php echo $key; ?>" value="<?php echo $this->escape($social->value); ?>"
                        data-bs-toggle="tooltip" title="<?php echo $this->escape(Factory::getApplication()->getLanguage()->hasKey($social->title . '_DESC') ? Text::_($social->title . '_DESC') : ''); ?>" />
                </td>
            </tr>
        <?php endforeach; ?>

        <?php if ($this->config->signature) : ?>
            <tr>
                <td>
                    <label for="signature">
                        <?php echo Text::_('COM_KUNENA_MYPROFILE_SIGNATURE'); ?>
                    </label>
                </td>
                <td>
                    <span class="hasTooltip" data-bs-toggle="tooltip" title="<?php echo Text::_('COM_KUNENA_MYPROFILE_SIGNATURE')
                                                                                    . '::' . Text::_('COM_KUNENA_MYPROFILE_SIGNATURE_DESC'); ?>">
                        <textarea class="input-xxlarge form-control"<?php echo (int) $this->config->maxSig > 0 ? ' maxlength="' . (int) $this->config->maxSig . '"' : ''; ?>
                            name="signature" id="signature" rows="10"
                            cols="30"><?php echo $this->escape($this->profile->signature); ?></textarea>
                    </span>
                </td>
            </tr>
        <?php endif; ?>
    </tbody>
</table>