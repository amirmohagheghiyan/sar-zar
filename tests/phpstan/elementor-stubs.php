<?php
/**
 * Minimal Elementor stubs for static analysis.
 *
 * @package SarZar
 */

namespace Elementor;

abstract class Controls_Stack {
	/** @param array<string,mixed> $args */
	public function start_controls_section( string $id, array $args = array() ): void {}
	public function end_controls_section(): void {}
	/** @param array<string,mixed> $args */
	public function add_control( string $id, array $args = array() ): bool { return true; }
	/** @param array<string,mixed> $args */
	public function add_group_control( string $type, array $args = array() ): void {}
	/** @return array<string,mixed> */
	public function get_settings_for_display() { return array(); }
	/** @return mixed */
	public function get_settings( string $key = '' ) { return null; }
}
abstract class Widget_Base extends Controls_Stack {}
class Controls_Manager {
	const SELECT = 'select';
	const TEXT = 'text';
	const COLOR = 'color';
	const SWITCHER = 'switcher';
	const TAB_STYLE = 'style';
}
class Group_Control_Typography {
	public static function get_type(): string { return 'typography'; }
}
class Editor {
	public function is_edit_mode(): bool { return false; }
}
class Plugin {
	/** @var Plugin */
	public static $instance;
	/** @var Editor */
	public $editor;
}

namespace Elementor\Core\DynamicTags;

abstract class Tag extends \Elementor\Controls_Stack {}

namespace Elementor\Modules\DynamicTags;

class Module {
	const TEXT_CATEGORY = 'text';
	const NUMBER_CATEGORY = 'number';
}
