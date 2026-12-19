<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Template.Agora
 * @subpackage      Layout.Widget
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

defined('_JEXEC') or die();

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Icons\KunenaIcons;
use Kunena\Forum\Libraries\Icons\KunenaSvgIcons;
use Kunena\Forum\Libraries\Login\KunenaLogin;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\User\KunenaUserHelper;

/*
 * Phones and tablets also get a tab bar fixed at the bottom of the screen, within reach of the thumb: the menu of the forum
 * (the button of the top bar moves there), the forum, the recent topics, the search and the own profile (for a guest a small menu
 * to sign in or to create an account).
 * From the breakpoint lg it is hidden (assets/scss/navigation.scss). The layout App has its own bar and replaces this layout.
 */
$me      = KunenaUserHelper::getMyself();
$view    = Factory::getApplication()->getInput()->getCmd('view');
$signIn  = !$me->exists();
$youUrl  = $signIn ? (KunenaLogin::getInstance()->getLoginURL() ?: Route::_('index.php?option=com_users&view=login')) : $me->getURL();
// Three lines, the icon of the button of the top bar (KunenaIcons::hamburger() is three dots, for the menus of the actions).
$menuIcon = KunenaFactory::getTemplate()->params->get('topicicontype') === 'fa'
    ? '<i class="fas fa-bars" aria-hidden="true"></i>'
    : KunenaSvgIcons::loadsvg('list');
// A signed-in user's menu of the top bar (Widget/Login/Logout, the same conditions) becomes the last tab of the bar on small
// screens: the button of their picture is placed over that tab (navigation.scss), which then only shows the label.
$userMenu = !$signIn && KunenaLogin::getInstance()->enabled() && KunenaFactory::getTemplate()->params->get('displayDropdownMenu');
$tabs    = [
    ['url' => KunenaRoute::_('index.php?option=com_kunena&view=category&layout=list'), 'icon' => KunenaIcons::home(), 'label' => 'COM_KUNENA_TEMPLATE_AGORA_TAB_FORUM', 'current' => \in_array($view, ['category', 'home', 'topic'], true)],
    ['url' => KunenaRoute::_('index.php?option=com_kunena&view=topics'), 'icon' => KunenaIcons::clock(), 'label' => 'COM_KUNENA_TEMPLATE_AGORA_TAB_RECENT', 'current' => $view === 'topics'],
    ['url' => KunenaRoute::_('index.php?option=com_kunena&view=search'), 'icon' => KunenaIcons::search(), 'label' => 'COM_KUNENA_TEMPLATE_AGORA_TAB_SEARCH', 'current' => $view === 'search'],
];

// A guest's tab opens a small menu above the bar (a popover): sign in, and create an account when the site takes new users.
$registerUrl = $signIn ? KunenaLogin::getInstance()->getRegistrationURL() : null;

if (!$userMenu && !$signIn) {
    $tabs[] = ['url' => $youUrl, 'icon' => KunenaIcons::user(), 'label' => 'COM_KUNENA_TEMPLATE_AGORA_TAB_YOU', 'current' => $view === 'user'];
}

?>

<nav class="navbar navbar-expand-lg agora-navbar" aria-label="<?php echo Text::_('COM_KUNENA_TEMPLATE_AGORA_KUNENA_MENU'); ?>">
    <div class="container-fluid">
        <button class="navbar-toggler" aria-expanded="false" aria-controls="offcanvasKunena" aria-label="<?php echo Text::_('COM_KUNENA_TEMPLATE_AGORA_KUNENA_MENU'); ?>"
                type="button" data-bs-target="#offcanvasKunena" data-bs-toggle="offcanvas">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="knav-offcanvas offcanvas offcanvas-start" id="offcanvasKunena" data-bs-scroll="false" tabindex="-1" role="dialog"
             aria-labelledby="offcanvasKunenaLabel">
            <div class="offcanvas-header">
                <h5 class="offcanvas-title" id="offcanvasKunenaLabel"><?php echo Text::_('COM_KUNENA_TEMPLATE_AGORA_KUNENA_MENU'); ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="<?php echo Text::_('JCLOSE'); ?>"></button>
            </div>
            <div class="offcanvas-body">
                <?php echo $this->subRequest('Widget/Menu'); ?>
            </div>
        </div>
        <div class="agora-navbar-end">
            <?php echo $this->subRequest('Widget/Login'); ?>
        </div>
    </div>
</nav>
<nav class="agora-tabbar" aria-label="<?php echo Text::_('COM_KUNENA_TEMPLATE_AGORA_TABBAR'); ?>">
    <ul>
        <li>
            <button type="button" aria-expanded="false" aria-controls="offcanvasKunena" data-bs-target="#offcanvasKunena" data-bs-toggle="offcanvas">
                <?php echo $menuIcon; ?>
                <span><?php echo Text::_('COM_KUNENA_TEMPLATE_AGORA_TAB_MENU'); ?></span>
            </button>
        </li>
        <?php foreach ($tabs as $tab) : ?>
            <li>
                <a href="<?php echo $tab['url']; ?>"<?php echo $tab['current'] ? ' aria-current="page"' : ''; ?>>
                    <?php echo $tab['icon']; ?>
                    <span><?php echo Text::_($tab['label']); ?></span>
                </a>
            </li>
        <?php endforeach; ?>
        <?php if ($userMenu) : ?>
            <li class="agora-tabbar-me" aria-hidden="true"><span><?php echo Text::_('COM_KUNENA_TEMPLATE_AGORA_TAB_YOU'); ?></span></li>
        <?php elseif ($signIn) : ?>
            <li>
                <button type="button" popovertarget="agora-tabbar-account" aria-haspopup="dialog">
                    <?php echo KunenaIcons::user(); ?>
                    <span><?php echo Text::_('COM_KUNENA_TEMPLATE_AGORA_TAB_SIGN_IN'); ?></span>
                </button>
            </li>
        <?php endif; ?>
    </ul>
</nav>
<?php if ($signIn && !$userMenu) : ?>
    <div class="agora-tabbar-account" id="agora-tabbar-account" popover role="dialog" aria-labelledby="agora-tabbar-account-title">
        <div class="agora-tabbar-account-head">
            <span class="agora-tabbar-account-face"><?php echo KunenaIcons::user(); ?></span>
            <span>
                <strong id="agora-tabbar-account-title"><?php echo Text::_('COM_KUNENA_PROFILEBOX_WELCOME'); ?></strong>
                <small><?php echo Text::_('COM_KUNENA_TEMPLATE_AGORA_ACCOUNT_INTRO'); ?></small>
            </span>
        </div>
        <a class="btn btn-primary" href="<?php echo $youUrl; ?>"><?php echo Text::_('COM_KUNENA_TEMPLATE_AGORA_TAB_SIGN_IN'); ?></a>
        <?php if ($registerUrl) : ?>
            <a class="btn btn-outline-secondary" href="<?php echo $registerUrl; ?>"><?php echo Text::_('COM_KUNENA_PROFILEBOX_CREATE_ACCOUNT'); ?></a>
        <?php endif; ?>
    </div>
<?php endif; ?>
