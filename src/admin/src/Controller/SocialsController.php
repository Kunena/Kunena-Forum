<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Administrator
 * @subpackage      Controllers
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Administrator\Controller;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\FormController;
use Joomla\CMS\Router\Route;
use Kunena\Forum\Libraries\Exception\KunenaException;
use Kunena\Forum\Libraries\Exception\KunenaValidationException;
use Kunena\Forum\Libraries\Form\KunenaFormValidator;

/**
 * Kunena Backend Socials Controller
 *
 * @since   Kunena 8.0
 */
class SocialsController extends FormController
{
    /**
     * @var     string
     * @since   Kunena 8.0
     */
    protected mixed $baseurl = 'index.php?option=com_kunena&view=socials';

    /**
     * Save the socials and stay on the page (apply) or go to the dashboard (save).
     *
     * @param   string|null  $key     The name of the primary key of the URL variable.
     * @param   string|null  $urlVar  The name of the URL variable if different from the primary key.
     *
     * @return  boolean
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    public function save($key = null, $urlVar = null)
    {
        $this->checkToken();

        if (!$this->app->getIdentity()->authorise('core.admin', 'com_kunena') && !$this->app->getIdentity()->authorise('core.options', 'com_kunena')) {
            $this->setRedirect(Route::_('index.php?option=com_kunena&view=cpanel', false), Text::_('JERROR_ALERTNOAUTHOR'), 'error');

            return false;
        }

        $data  = $this->input->post->get('jform', [], 'array');
        $model = $this->getModel('Socials', 'Administrator');
        $form  = $model->getForm($data, false);

        // The rows of the admin come back in the form after a refused save (the model reads them from the state of the user): the
        // page showed the saved websites again, and every row added or changed since was lost.
        // A refusal of the form or of the model is an exception with its reasons (getError() of the model is deprecated).
        $refused = [];

        try {
            if (!$form) {
                throw new KunenaException(Text::_('JGLOBAL_VALIDATION_FORM_FAILED'));
            }

            $model->save(KunenaFormValidator::validate($form, $data));
        } catch (KunenaValidationException $e) {
            $refused = $e->getMessages();
        } catch (Exception $e) {
            $refused = [$e->getMessage()];
        }

        if (!empty($refused)) {
            $this->app->setUserState('com_kunena.edit.socials.data', $data);

            foreach ($refused as $message) {
                $this->app->enqueueMessage($message, 'error');
            }

            $this->setRedirect(Route::_($this->baseurl, false));

            return false;
        }

        $this->app->setUserState('com_kunena.edit.socials.data', null);
        $this->app->enqueueMessage(Text::_('COM_KUNENA_A_SOCIALS_SAVED'), 'success');

        $this->setRedirect(Route::_($this->task === 'apply' ? $this->baseurl : 'index.php?option=com_kunena&view=cpanel', false));

        return true;
    }

    /**
     * Go back to the dashboard.
     *
     * @param   string|null  $key  The name of the primary key of the URL variable.
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     */
    public function cancel($key = null)
    {
        // The rows of a refused save are kept for the form: after Close the page showed them again as if they were the saved ones.
        $this->app->setUserState('com_kunena.edit.socials.data', null);
        $this->setRedirect(Route::_('index.php?option=com_kunena&view=cpanel', false));

        return true;
    }
}
