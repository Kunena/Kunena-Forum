<?php
/**
 * Kunena Component
 * @package Kunena.Build
 *
 * @Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link https://www.kunena.org
 **/

// Never use this file in any code - it is only here to provide declarations for external functions
defined('KUNENA_NOT_DEFINED') or die();

// dummy definitions of external classes and functions to avoid zend studio warnings and errors

/**
 * @package     ${NAMESPACE}
 *
 * @since       version
 */
class Kunena {
	/**
	 * @return void
	 * @since Kunena
	 */
	static function isSvn() {}
}

// AlphaUserPoints

/**
 * @package     ${NAMESPACE}
 *
 * @since       version
 */
class AlphaUserPointsHelper {}

// JUpgrage

/**
 * @package     ${NAMESPACE}
 *
 * @since       version
 */
class jUpgrade {};

/**
 * @package     ${NAMESPACE}
 *
 * @since       version
 */
class jUpgradeExtensions {};

// GeSHi

/**
 * @package     ${NAMESPACE}
 *
 * @since       version
 */
class GeSHi {
	function enable_keyword_links() {}

	/**
	 *
	 * @return string
	 *
	 * @since version
	 */
	function parse_code() { return ''; }
};

// XCache
/**
 *
 */
define('XC_TYPE_PHP', 1);
