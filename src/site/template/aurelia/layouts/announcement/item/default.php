<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Template.Aurelia
 * @subpackage      Layout.Announcement
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

defined('_JEXEC') or die();

$actions      = $this->getActions();
?>
<h1 class="h3">
    <?php echo $this->announcement->displayField('title'); ?>

    <?php if ($this->announcement->showdate) :
        ?>
        <small data-bs-toggle="tooltip" title="<?php echo $this->announcement->displayField('created', 'ago'); ?>">
            <?php echo $this->announcement->displayField('created', 'date_today'); ?>
        </small>
    <?php endif; ?>
</h1>

<?php if (!empty($actions)) :
    ?>
    <div class="mb-3">
        <?php echo implode(' ', $actions); ?>
    </div>
<?php endif; ?>

<div class="shadow-lg rounded p-4 mb-4">
    <div><?php echo $this->announcement->displayField('sdescription'); ?></div>
    <div><?php echo $this->announcement->displayField('description'); ?></div>
</div>
