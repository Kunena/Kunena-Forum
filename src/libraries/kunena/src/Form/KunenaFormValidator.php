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

namespace Kunena\Forum\Libraries\Form;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Event\Model\BeforeValidateDataEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Kunena\Forum\Libraries\Exception\KunenaValidationException;

/**
 * The filter and the validation of the data of a form, as FormModel::validate() of Joomla makes them (the content plugins get the
 * data first), with an exception for refused data: FormModel::validate() keeps its reasons with setError(), which the controllers
 * read with getError() and getErrors(), deprecated since Joomla 3.1.4 ("catch thrown Exceptions instead").
 *
 * @since   Kunena 8.0
 */
abstract class KunenaFormValidator
{
    /**
     * The filtered data of the form.
     *
     * @param   Form         $form   The form.
     * @param   array        $data   The data of the request.
     * @param   string|null  $group  The group of the fields to validate.
     *
     * @return  array
     *
     * @throws  KunenaValidationException  The data is refused (each reason in getMessages()).
     * @since   Kunena 8.0
     */
    public static function validate(Form $form, array $data, ?string $group = null): array
    {
        $dispatcher = Factory::getApplication()->getDispatcher();

        // The content plugins may change the data before it is validated, as for the forms of Joomla.
        PluginHelper::importPlugin('content', null, true, $dispatcher);

        $data = $dispatcher->dispatch('onContentBeforeValidateData', new BeforeValidateDataEvent('onContentBeforeValidateData', [
            'subject' => $form,
            'data'    => &$data,
        ]))->getArgument('data', $data);

        $result = $form->process($data, $group);

        if ($result instanceof Exception) {
            throw new KunenaValidationException([$result->getMessage()]);
        }

        if ($result === false) {
            $messages = array_map(static fn ($error): string => $error instanceof Exception ? $error->getMessage() : (string) $error, $form->getErrors());

            throw new KunenaValidationException($messages ?: [Text::_('JGLOBAL_VALIDATION_FORM_FAILED')]);
        }

        return $result;
    }
}
