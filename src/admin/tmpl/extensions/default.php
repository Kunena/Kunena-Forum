<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Administrator.Template
 * @subpackage      Extensions
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 *
 * Kunena > Plugins > Install. Install and Update send the address of the file on kunena.org to the installer of Joomla (Install
 * from URL), which downloads and installs it, then comes back here.
 **/

defined('_JEXEC') or die();

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Kunena\Forum\Administrator\View\Extensions\HtmlView;

/**
 * The template runs inside the view (its loadTemplate()), which may read its protected properties.
 *
 * @var HtmlView $this
 * @psalm-scope-this HtmlView
 */

$installer = Route::_('index.php?option=com_installer&task=install.install', false);
$return    = base64_encode('index.php?option=com_kunena&view=extensions');
$stability = ['dev' => 'COM_KUNENA_EXTENSIONS_STABILITY_DEV', 'alpha' => 'COM_KUNENA_EXTENSIONS_STABILITY_ALPHA', 'beta' => 'COM_KUNENA_EXTENSIONS_STABILITY_BETA', 'rc' => 'COM_KUNENA_EXTENSIONS_STABILITY_RC'];
?>
<div id="kunena" class="kd-extensions">
    <?php if ($this->failure !== '') : ?>
        <div class="alert alert-warning" role="alert">
            <?php echo Text::sprintf('COM_KUNENA_EXTENSIONS_FAILED', $this->escape($this->failure)); ?>
        </div>
    <?php elseif (!$this->items) : ?>
        <div class="alert alert-info" role="alert">
            <?php echo Text::sprintf('COM_KUNENA_EXTENSIONS_EMPTY', $this->escape($this->series)); ?>
        </div>
    <?php else : ?>
        <table class="table" id="extensionList">
            <caption class="visually-hidden"><?php echo Text::_('COM_KUNENA_EXTENSIONS_TITLE'); ?></caption>
            <thead>
                <tr>
                    <th scope="col"><?php echo Text::_('COM_KUNENA_EXTENSIONS_COL_EXTENSION'); ?></th>
                    <th scope="col" class="d-none d-md-table-cell"><?php echo Text::_('COM_KUNENA_EXTENSIONS_COL_TYPE'); ?></th>
                    <th scope="col"><?php echo Text::_('COM_KUNENA_EXTENSIONS_COL_LATEST'); ?></th>
                    <th scope="col"><?php echo Text::_('COM_KUNENA_EXTENSIONS_COL_INSTALLED'); ?></th>
                    <th scope="col" class="text-end"><span class="visually-hidden"><?php echo Text::_('COM_KUNENA_EXTENSIONS_COL_ACTION'); ?></span></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($this->items as $item) : ?>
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
                        <td class="d-none d-md-table-cell">
                            <?php echo Text::_('COM_KUNENA_EXTENSIONS_TYPE_' . strtoupper($item['type'])); ?>
                            <?php if ($item['type'] === 'plugin' && $item['folder'] !== '') : ?>
                                <div class="small text-muted"><?php echo $this->escape($item['folder']); ?></div>
                            <?php endif; ?>
                        </td>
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
                                <form action="<?php echo $this->escape($installer); ?>" method="post" class="d-inline">
                                    <button type="submit" class="btn btn-sm text-nowrap <?php echo $item['status'] === 'update' ? 'btn-warning' : 'btn-primary'; ?>">
                                        <span class="icon-<?php echo $item['status'] === 'update' ? 'refresh' : 'download'; ?>" aria-hidden="true"></span>
                                        <?php echo $item['status'] === 'update'
                                            ? Text::sprintf('COM_KUNENA_EXTENSIONS_ACTION_UPDATE', $this->escape($item['version']))
                                            : Text::_('COM_KUNENA_EXTENSIONS_ACTION_INSTALL'); ?>
                                        <span class="visually-hidden"><?php echo $this->escape($item['title']); ?></span>
                                    </button>
                                    <input type="hidden" name="installtype" value="url">
                                    <input type="hidden" name="install_url" value="<?php echo $this->escape($item['download']); ?>">
                                    <input type="hidden" name="return" value="<?php echo $return; ?>">
                                    <?php echo HTMLHelper::_('form.token'); ?>
                                </form>
                            <?php elseif ($item['status'] !== 'installed' && $item['page'] !== '') : ?>
                                <a class="btn btn-sm text-nowrap btn-outline-secondary" href="<?php echo $this->escape($item['page']); ?>" target="_blank" rel="noopener noreferrer">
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
</div>
