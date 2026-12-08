<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Framework
 * @subpackage      Form
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Form\Field;

\defined('_JEXEC') or die;

use Joomla\CMS\Form\Field\TextareaField;
use Joomla\CMS\Language\Text;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicLockReason;

/**
 * The reasons to lock a topic: the list was two lines high, so the first of the three reasons was out of sight, and the reasons are
 * language keys (COM_KUNENA_TOPIC_LOCK_REASON_SOLVED) which say little to an administrator. The field is as high as the list, and
 * shows under it the reasons as the visitors see them; a key which has no text is marked.
 *
 * @since   Kunena 8.0
 */
class LockReasonsField extends TextareaField
{
    /**
     * The form field type.
     *
     * @var    string
     *
     * @since   Kunena 8.0
     */
    protected $type = 'LockReasons';

    /**
     * The lines of the field: every reason and an empty line for a new one, at least 4.
     *
     * @param   string[]  $reasons  The reasons of the list.
     *
     * @return  integer
     *
     * @since   Kunena 8.0
     */
    public static function rowsFor(array $reasons): int
    {
        return max(4, \count($reasons) + 1);
    }

    /**
     * The reasons as the visitors see them.
     *
     * @param   string[]  $reasons  The reasons of the list.
     *
     * @return  string  The HTML.
     *
     * @since   Kunena 8.0
     */
    public static function preview(array $reasons): string
    {
        if (!$reasons) {
            return '<div class="form-text">' . Text::_('COM_KUNENA_A_LOCK_REASONS_NONE') . '</div>';
        }

        $items = [];

        foreach ($reasons as $reason) {
            $text = Text::_($reason);

            // A language key which has no text: the visitors would see the key.
            if ($text === $reason && preg_match('/^[A-Z][A-Z0-9_]*_[A-Z0-9_]+$/', $reason)) {
                $items[] = '<span class="badge bg-warning text-dark" title="' . htmlspecialchars(Text::_('COM_KUNENA_A_LOCK_REASONS_NO_TEXT'), ENT_QUOTES, 'UTF-8') . '">'
                    . htmlspecialchars($reason, ENT_QUOTES, 'UTF-8') . '</span>';
            } else {
                $items[] = '<span class="badge bg-secondary">' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</span>';
            }
        }

        return '<div class="form-text">' . Text::_('COM_KUNENA_A_LOCK_REASONS_PREVIEW') . ' ' . implode(' ', $items) . '</div>';
    }

    /**
     * The field, as high as the list, and the reasons as the visitors see them.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    protected function getInput()
    {
        $reasons    = KunenaTopicLockReason::parse(\is_string($this->value) ? $this->value : '');
        $this->rows = self::rowsFor($reasons);

        return parent::getInput() . self::preview($reasons);
    }
}
