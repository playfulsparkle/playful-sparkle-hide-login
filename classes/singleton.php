<?php

namespace PlayfulSparkle\HideLogin;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provide reusable singleton construction for plugin components.
 *
 * Consuming classes must implement a protected init() method. The trait creates
 * one instance, prevents external construction and cloning, and registers WordPress
 * hooks through init() as part of first-instance initialization.
 *
 * @package PlayfulSparkle\HideLogin
 */
trait Singleton {

	/**
	 * Shared instance for the consuming class.
	 *
	 * @var self
	 */
	protected static $instance;

	/**
	 * Return the one instance of the consuming class, creating it on first use.
	 *
	 * @return static The shared consuming-class instance.
	 */
	final public static function get_instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new static;
		}

		return self::$instance;
	}

	/**
	 * Initialize a consuming singleton instance.
	 *
	 * WordPress code can obtain instances only through get_instance().
	 */
	private function __construct() {
		$this->init();
	}

	/**
	 * Define initialization hooks in the consuming class.
	 *
	 * @return void
	 */
	protected function init() {}

	/**
	 * Prevent consumers from cloning the singleton.
	 *
	 * @return void
	 */
	final public function __clone() {
	}

	/**
	 * Prevent consumers from restoring the singleton from serialized state.
	 *
	 * @return void
	 */
	final public function __wakeup() {
	}
}
