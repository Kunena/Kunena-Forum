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

use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\WebAsset\WebAssetManager;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\Version\KunenaVersion;

/** @var WebAssetManager $wa */
$wa = $this->document->getWebAssetManager();
$wa->useScript('table.columns')
    ->useScript('multiselect');

$app       = Factory::getApplication();
$user      = $this->getCurrentUser();
$userId    = $user->id;
?>

<form action="<?php echo KunenaRoute::_('administrator/index.php?option=com_kunena&view=templates') ?>" method="post" id="adminForm" name="adminForm">
    <div class="row">
        <div class="col-md-12">
            <div id="j-main-container" class="j-main-container">
                <div class="btn-group float-end d-none d-md-block">
                    <label for="limit" class="element-invisible"><?php echo Text::_('JFIELD_PLG_SEARCH_SEARCHLIMIT_DESC'); ?></label>
                </div>
                <table class="table" data-name="kunena-templates">
                    <thead>
                        <tr>
                            <td class="w-1 text-center"></td>
                            <th scope="col" class="w-10">
                                <?php echo Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_TEMPLATE_NAME'); ?>
                            </th>
                            <th scope="col" class="w-1 text-center">
                                <?php echo Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_DEFAULT'); ?>
                            </th>
                            <th scope="col" class="w-20 d-none d-md-table-cell">
                                <?php echo Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_AUTHOR'); ?>
                            </th>
                            <th scope="col" class="w-10 d-none d-md-table-cell">
                                <?php echo Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_VERSION'); ?>
                            </th>
                            <th scope="col" class="w-10 d-none d-md-table-cell">
                                <?php echo Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_DATE'); ?>
                            </th>
                            <th scope="col" class="w-15 d-none d-md-table-cell">
                                <?php echo Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_AUTHOR_URL'); ?>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $i = 0;
                        $img_no  = '<span class="icon-unfeatured" aria-hidden="true"></span>';
                        $img_yes = '<span class="icon-color-featured icon-star" aria-hidden="true"></span>';

                        foreach ($this->templates as $id => $row) :
                            ?>
                            <tr>
                                <td class="text-center">
                                    <input type="radio" aria-label="<?php echo $this->escape($row->name); ?>" id="cb<?php echo $i; ?>" name="cid[]" value="<?php echo $this->escape($row->directory); ?>" data-kunena-checked />
                                </td>
                                <th>
                                    <?php // The picture of the template is shown at its link. It was in a title, which shows the code of the image.
                                    $picture = '/components/com_kunena/template/' . $row->directory . '/assets/images/template_thumbnail.png';
                                    $tip     = is_file(JPATH_SITE . $picture) ? 'kunena-template-tip' . $i : ''; ?>
                                    <a href="<?php echo Route::_('index.php?option=com_kunena&view=template&layout=edit&name=' . $this->escape($row->directory)); ?>"<?php echo $tip !== '' ? ' aria-describedby="' . $tip . '"' : ''; ?>>
                                        <?php echo $this->escape($row->name); ?></a>
                                    <?php if ($tip !== '') : ?>
                                        <div role="tooltip" id="<?php echo $tip; ?>">
                                            <img loading="lazy" src="<?php echo $this->escape(Uri::root(true) . $picture); ?>" alt="<?php echo $this->escape($row->name); ?>" width="200" height="145">
                                        </div>
                                    <?php endif; ?>
                                </th>
                                <td class="text-center tbody-icon">
                                    <?php // The default is chosen by choosing another one: there is no task to unset it (its star sent a task which the
                                    // controller does not have, and the click gave an error page). ?>
                                    <?php if ($row->published) : ?>
                                        <?php echo $img_yes; ?>
                                        <span class="visually-hidden"><?php echo Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_DEFAULT'); ?></span>
                                    <?php else : ?>
                                        <a href="#" data-kunena-item="cb<?php echo $i; ?>" data-kunena-item-task="template.publish" aria-label="<?php echo $this->escape(Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_DEFAULT') . ': ' . $row->name); ?>">
                                            <?php echo $img_no; ?>
                                        </a>
                                    <?php endif; ?>
                                </td>
                                <td class="d-none d-md-table-cell">
                                    <?php echo $row->authorEmail ? '<a href="mailto:' . $this->escape($row->authorEmail) . '">' . $this->escape($row->author) . '</a>' : $this->escape($row->author); ?>
                                </td>
                                <td class="d-none d-md-table-cell">
                                    <?php echo $this->escape($row->version); ?>
                                </td>
                                <td class="d-none d-md-table-cell">
                                    <?php echo $this->escape($row->creationdate); ?>
                                </td>
                                <td class="d-none d-md-table-cell">
                                    <a href="<?php echo $this->escape($row->authorUrl); ?>" target="_blank" rel="noopener noreferrer"><?php echo $this->escape($row->authorUrl); ?></a>
                                </td>
                            </tr>
                            <?php $i++;
                        endforeach; ?>
                    </tbody>
                </table>
                <?php echo $this->pagination->getListFooter(); ?>

                <?php // The templates of kunena.org, in place of the premium templates of update.kunena.org. ?>
                <div class="d-flex align-items-baseline justify-content-between mt-5">
                    <h2><?php echo Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_KUNENA_ORG'); ?></h2>
                    <a class="btn btn-sm btn-outline-secondary" href="<?php echo Route::_('index.php?option=com_kunena&view=templates&refresh=1'); ?>">
                        <span class="icon-refresh" aria-hidden="true"></span> <?php echo Text::_('COM_KUNENA_EXTENSIONS_REFRESH'); ?>
                    </a>
                </div>
                <p><?php echo Text::sprintf('COM_KUNENA_A_TEMPLATE_MANAGER_KUNENA_ORG_INTRO', $this->escape($this->kunenaOrgSeries)); ?></p>
                <?php if ($this->kunenaOrgFailure !== '') : ?>
                    <div class="alert alert-warning" role="alert">
                        <?php echo Text::sprintf('COM_KUNENA_EXTENSIONS_FAILED', $this->escape($this->kunenaOrgFailure)); ?>
                    </div>
                <?php elseif (!$this->kunenaOrgItems) : ?>
                    <div class="alert alert-info" role="alert">
                        <?php echo Text::sprintf('COM_KUNENA_A_TEMPLATE_MANAGER_KUNENA_ORG_EMPTY', $this->escape($this->kunenaOrgSeries)); ?>
                    </div>
                <?php else : ?>
                    <?php $stability = ['dev' => 'COM_KUNENA_EXTENSIONS_STABILITY_DEV', 'alpha' => 'COM_KUNENA_EXTENSIONS_STABILITY_ALPHA', 'beta' => 'COM_KUNENA_EXTENSIONS_STABILITY_BETA', 'rc' => 'COM_KUNENA_EXTENSIONS_STABILITY_RC']; ?>
                    <table class="table" id="kunenaOrgTemplates" data-name="kunena-org-templates">
                        <thead>
                            <tr>
                                <th scope="col"><?php echo Text::_('COM_KUNENA_A_TEMPLATE_MANAGER_TEMPLATE_NAME'); ?></th>
                                <th scope="col"><?php echo Text::_('COM_KUNENA_EXTENSIONS_COL_LATEST'); ?></th>
                                <th scope="col"><?php echo Text::_('COM_KUNENA_EXTENSIONS_COL_INSTALLED'); ?></th>
                                <th scope="col" class="text-end"><span class="visually-hidden"><?php echo Text::_('COM_KUNENA_EXTENSIONS_COL_ACTION'); ?></span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($this->kunenaOrgItems as $item) : ?>
                                <tr>
                                    <th scope="row" class="fw-normal">
                                        <div class="d-flex align-items-start gap-3">
                                            <?php if ($item['thumbnail'] !== '') : ?>
                                                <img src="<?php echo $this->escape($item['thumbnail']); ?>" alt="" width="128" height="80" loading="lazy" decoding="async"
                                                    class="d-none d-sm-block flex-shrink-0 rounded border" style="object-fit: cover;">
                                            <?php endif; ?>
                                            <div>
                                                <?php if ($item['page'] !== '') : ?>
                                                    <a href="<?php echo $this->escape($item['page']); ?>" target="_blank" rel="noopener noreferrer" class="fw-bold"><?php echo $this->escape($item['title']); ?></a>
                                                <?php else : ?>
                                                    <span class="fw-bold"><?php echo $this->escape($item['title']); ?></span>
                                                <?php endif; ?>
                                                <?php if ($item['summary'] !== '') : ?>
                                                    <div class="small text-muted"><?php echo $this->escape($item['summary']); ?></div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </th>
                                    <td>
                                        <?php echo $this->escape($item['version']); ?>
                                        <?php if (isset($stability[$item['stability']])) : ?>
                                            <span class="badge bg-warning text-dark"><?php echo Text::_($stability[$item['stability']]); ?></span>
                                        <?php endif; ?>
                                        <?php if ($item['security']) : ?>
                                            <span class="badge bg-danger"><?php echo Text::_('COM_KUNENA_EXTENSIONS_SECURITY'); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($item['installed'] === null) : ?>
                                            <span class="text-muted"><?php echo Text::_('COM_KUNENA_EXTENSIONS_NOT_INSTALLED'); ?></span>
                                        <?php else : ?>
                                            <?php echo $this->escape($item['installed']); ?>
                                            <?php if ($item['status'] === 'installed') : ?>
                                                <span class="badge bg-success"><?php echo Text::_('COM_KUNENA_EXTENSIONS_UP_TO_DATE'); ?></span>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <?php if ($item['status'] !== 'installed' && $item['download'] !== '') : ?>
                                            <?php // The form of the install is under this one: a form may not be inside another. ?>
                                            <button type="submit" form="kunena-template-url" name="install_url" value="<?php echo $this->escape($item['download']); ?>"
                                                class="btn btn-sm text-nowrap <?php echo $item['status'] === 'update' ? 'btn-warning' : 'btn-primary'; ?>">
                                                <span class="icon-<?php echo $item['status'] === 'update' ? 'refresh' : 'download'; ?>" aria-hidden="true"></span>
                                                <?php echo $item['status'] === 'update'
                                                    ? Text::sprintf('COM_KUNENA_EXTENSIONS_ACTION_UPDATE', $this->escape($item['version']))
                                                    : Text::_('COM_KUNENA_EXTENSIONS_ACTION_INSTALL'); ?>
                                                <span class="visually-hidden"><?php echo $this->escape($item['title']); ?></span>
                                            </button>
                                        <?php elseif ($item['status'] !== 'installed' && $item['page'] !== '') : ?>
                                            <a class="btn btn-sm btn-outline-secondary text-nowrap" href="<?php echo $this->escape($item['page']); ?>" target="_blank" rel="noopener noreferrer">
                                                <?php echo Text::_($item['paid'] ? 'COM_KUNENA_EXTENSIONS_PAID' : 'COM_KUNENA_EXTENSIONS_ON_SITE'); ?>
                                                <span class="visually-hidden"><?php echo $this->escape($item['title']); ?></span>
                                            </a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>

                <input type="hidden" name="task" value="" />
                <input type="hidden" name="boxchecked" value="0" />
                <?php echo HTMLHelper::_('form.token'); ?>
            </div>
        </div>
    </div>
</form>
<form action="<?php echo KunenaRoute::_('administrator/index.php?option=com_kunena&task=templates.installurl'); ?>" method="post" id="kunena-template-url">
    <?php echo HTMLHelper::_('form.token'); ?>
</form>
<div class="mt-3 text-center small">
    <?php echo KunenaVersion::getLongVersionHTML(); ?>
</div>