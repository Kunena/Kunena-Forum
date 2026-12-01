<?php

/**
 * Kunena Component
 *
 * @package       Kunena.Framework
 * @subpackage    Route
 *
 * @copyright     Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license       https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link          https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Route;

\defined('_JEXEC') or die();

/**
 * The scheme, the host and the port of the site for the links of an e-mail (see KunenaRoute::siteHost()).
 *
 * @since   Kunena 8.0
 */
abstract class KunenaSiteHost
{
    /**
     * The scheme, host and port of the configured address of the site, or the given one of the request when none (or no http
     * address) is configured.
     *
     * @param   string  $liveSite  The address of the site of the configuration of Joomla (live_site).
     * @param   string  $request   The scheme, host and port of the request.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    public static function of(string $liveSite, string $request): string
    {
        $parts = parse_url(trim($liveSite));

        if (\is_array($parts) && !empty($parts['host']) && \in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)) {
            return strtolower($parts['scheme']) . '://' . $parts['host'] . (isset($parts['port']) ? ':' . (int) $parts['port'] : '');
        }

        return $request;
    }
}
