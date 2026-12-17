<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Template.Aurelia
 * @subpackage      Layout.Search
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

defined('_JEXEC') or die();

use Joomla\CMS\Language\Text;

if (empty($this->results)) {
    return;
}

?>
<h2 class="mt-4 mb-3">
    <?php echo Text::_('COM_KUNENA_SEARCH_RESULTS'); ?>
    <small>
        (<?php echo Text::sprintf('COM_KUNENA_FORUM_SEARCH', $this->escape($this->state->get('searchwords'))); ?>)
    </small>
</h2>

<?php if ($this->error) :
    ?>
    <div class="alert alert-danger" role="alert">
        <?php echo $this->error; ?>
    </div>
<?php endif; ?>

<?php
foreach ($this->results as $message) {
    echo $this->subLayout('Search/Results/Row')->set('message', $message)->set('config', $this->config)->set('ktemplate', $this->ktemplate)->set('searchwords', (array) ($this->searchwords ?? []));
}
?>

<div class="mt-3">
<?php
$start = $this->pagination->limitstart + 1;
$stop  = $this->pagination->limitstart + count($this->results);
$range = $start . ' - ' . $stop;
?>
<div role="status"><?php echo Text::sprintf('COM_KUNENA_FORUM_SEARCHRESULTS', $range, $this->pagination->total); ?></div>
<?php echo $this->subLayout('Widget/Pagination/List')->set('pagination', $this->pagination); ?>
</div>
