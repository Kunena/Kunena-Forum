<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Template.Aurelia
 * @subpackage      Layout.Widget
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site;

\defined('_JEXEC') or die();

// The message of the exception is text: it can hold a value of the request.
$header  = htmlspecialchars((string) ($this->header ?? ''), ENT_QUOTES, 'UTF-8');
$message = htmlspecialchars((string) ($this->message ?? ''), ENT_QUOTES, 'UTF-8');
?>
<h1><?php echo $message === '' ? $header : $header . ' : ' . $message; ?></h1>
