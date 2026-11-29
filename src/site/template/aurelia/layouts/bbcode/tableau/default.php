<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Template.Aurelia
 * @subpackage      Layout.BBCode
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site;

\defined('_JEXEC') or die();

// [tableau height=1000]https://public.tableau.com/views/VGContest_InteractiveFiscalCalendar_ShinichiroMurakami/FYCalendar?:embed=y&:embed_code_version=3&:loadOrderID=0&:display_count=y&publish=yes&:origin=viz_share_link[/tableau]

// Display visual analytics from https://www.tableau.com/, with the element <tableau-viz> of the Embedding API v3 of Tableau.

// The address of the view is in attributes: its names are encoded (with the quotes).
$src = htmlspecialchars(
    'https://public.tableau.com/views/' . $this->vizualization . '/' . $this->vizualizationTab,
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
);

// The height of the tag, or the full width and 3/4 of it.
$height = (int) ($this->height ?? 0);
?>

<div class="kunena-tableau"<?php echo $height > 0 ? '' : ' style="aspect-ratio: 4 / 3"'; ?>>
    <tableau-viz src="<?php echo $src; ?>" width="100%" height="<?php echo $height > 0 ? $height . 'px' : '100%'; ?>" toolbar="bottom" style="display: block; height: 100%"></tableau-viz>
    <noscript>
        <a href="<?php echo $src; ?>" rel="nofollow noopener noreferrer" target="_blank"><?php echo $src; ?></a>
    </noscript>
</div>
<script type="module" src="https://public.tableau.com/javascripts/api/tableau.embedding.3.latest.min.js"></script>
