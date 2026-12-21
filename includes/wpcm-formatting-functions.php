<?php
/**
 * Formatting
 *
 * Functions for formatting data.
 *
 * @author      ClubPress
 * @category    Core
 * @package     WPClubManager/Functions
 * @version     2.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

/**
 * Clean variables
 *
 * @access public
 * @param string $var
 * @return string
 */
function wpcm_clean( $var ) {

	return sanitize_text_field( $var );
}

/**
 * Subvalue sorting.
 *
 * @access public
 *
 * @param array  $a
 * @param string $subkey
 *
 * @return array
 */
function subval_sort( $a, $subkey ) {

	$b = array();

	foreach ( $a as $k => $v ) {

		$b[ $k ] = strtolower( $v[ $subkey ] ?? '' );
	}

	if ( ! empty( $b ) ) {

		asort( $b );

		foreach ( $b as $key => $val ) {

			$c[] = $a[ $key ];
		}

		return $c;
	}

	return array();
}

/**
 * @param array $arr
 * @param mixed $key
 * @param mixed $default
 *
 * @return mixed|null
 */
function wpcm_array_value( $arr = array(), $key = 0, $default = null ) {
	return ( isset( $arr[ $key ] ) ? $arr[ $key ] : $default );
}

/**
 * Array values to integer.
 *
 * @access public
 * @param string &$value
 * @param string $key
 * @return void
 */
if ( ! function_exists( 'wpcm_array_values_to_int' ) ) {
	/**
	 * @param mixed  $value
	 * @param string $key
	 *
	 * @return void
	 */
	function wpcm_array_values_to_int( &$value, $key ) {

		$value = (int) $value;
	}
}

/**
 * Filter checked arrays.
 *
 * @access public
 * @param string $value
 * @return mixed
 */
if ( ! function_exists( 'wpcm_array_filter_checked' ) ) {
	/**
	 * @param array $value
	 *
	 * @return bool
	 */
	function wpcm_array_filter_checked( $value ) {

		return ( array_key_exists( 'checked', $value ) );
	}
}

/**
 * let_to_num function.
 *
 * This function transforms the php.ini notation for numbers (like '2M') to an integer.
 *
 * @param mixed $size
 *
 * @return int
 */
function wpcm_let_to_num( $size ) {
	$size = trim( (string) $size );
	$l    = strtoupper( substr( $size, -1 ) );

	if ( ! in_array( $l, array( 'P', 'T', 'G', 'M', 'K' ), true ) ) {
		// Plain bytes, or -1 for no limit.
		return (int) $size;
	}

	$ret = (int) substr( $size, 0, -1 );

	// Each unit falls through to the smaller ones below it.
	switch ( $l ) {
		case 'P':
			$ret *= 1024;
			// no break.
		case 'T':
			$ret *= 1024;
			// no break.
		case 'G':
			$ret *= 1024;
			// no break.
		case 'M':
			$ret *= 1024;
			// no break.
		case 'K':
			$ret *= 1024;
	}
	return $ret;
}

/**
 * Dropdown posts function.
 *
 * @access public
 *
 * @param array $args
 *
 * @return void
 */
function wpcm_dropdown_posts( $args = array() ) {

	$defaults = array(
		'show_option_none' => false,
		'numberposts'      => -1,
		'posts_per_page'   => -1,
		'orderby'          => 'title',
		'order'            => 'ASC',
		'name'             => null,
		'id'               => null,
		'selected'         => null,
		'class'            => null,
		'multiple'         => false,
	);

	$args = array_merge( $defaults, $args );

	if ( ! $args['id'] ) {

		$args['id'] = $args['name'];
	}
	$multiple_attr = $args['multiple'] ? ' multiple' : '';
		echo '<select name="' . esc_attr( $args['name'] ) . '" id="' . esc_attr( $args['id'] ) . '" class="postform ' . esc_attr( $args['class'] ) . ' chosen_select"' . $multiple_attr . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		unset( $args['name'], $args['multiple'] );
	if ( $args['show_option_none'] ) {

		echo '<option value=""' . ( '' === $args['selected'] ? ' selected' : '' ) . '>' . esc_html( $args['show_option_none'] ) . '</option>';
	}

	$posts = get_posts( $args );

	foreach ( $posts as $post ) {

		$name = get_the_title( $post->ID );

		if ( isset( $args['post_type'] ) && 'wpcm_match' === $args['post_type'] ) {

			$timestamp   = strtotime( $post->post_date );
			$date_format = get_option( 'date_format' );
			$name        = date_i18n( $date_format, $timestamp ) . ' - ' . $name;
		}

		echo '<option class="level-0" value="' . esc_attr( $post->ID ) . '"' . ( (int) $post->ID === (int) $args['selected'] ? ' selected' : '' ) . '>' . esc_html( $name ) . '</option>';
	}

	echo '</select>';
}

/**
 * Dropdown taxonomies function.
 *
 * @access public
 *
 * @param array $args
 *
 * @return bool
 */
function wpcm_dropdown_taxonomies( $args = array() ) {

	$defaults = array(
		'show_option_all'  => false,
		'show_option_none' => false,
		'taxonomy'         => null,
		'name'             => null,
		'id'               => null,
		'selected'         => null,
		'hide_empty'       => false,
		'meta_key'         => 'tax_position',
		'meta_compare'     => 'NUMERIC',
		'orderby'          => 'meta_value_num',
		'values'           => 'slug',
		'class'            => null,
		'attribute'        => null,
		'placeholder'      => null,
		'chosen'           => false,
	);

	$args = array_merge( $defaults, $args );

	if ( ! $args['taxonomy'] ) {
		return false;
	}

	$get_terms_args = $args;
	unset( $get_terms_args['name'] );

	// When ordering by a meta value, use a LEFT-JOIN meta_query so that terms
	// created outside wp-admin (REST, importers, WP-CLI) that have no
	// tax_position meta are still included in the list.
	if ( ! empty( $get_terms_args['meta_key'] ) && empty( $get_terms_args['meta_query'] ) ) {
		$meta_key = $get_terms_args['meta_key'];
		unset( $get_terms_args['meta_key'] );
		unset( $get_terms_args['meta_compare'] );
		$get_terms_args['meta_query'] = array(
			'relation'       => 'OR',
			'position_order' => array(
				'key'     => $meta_key,
				'compare' => 'EXISTS',
			),
			array(
				'key'     => $meta_key,
				'compare' => 'NOT EXISTS',
			),
		);
		// Only replace the default meta_value_num orderby with the named clause;
		// preserve any custom orderby and order the caller already supplied.
		if ( 'meta_value_num' === $get_terms_args['orderby'] ) {
			$get_terms_args['orderby'] = 'position_order';
		}
	}

	$terms = get_terms( $get_terms_args );
	$name  = ( $args['name'] ) ? $args['name'] : $args['taxonomy'];
	$id    = ( $args['id'] ) ? $args['id'] : $name;

	unset( $args['name'] );
	unset( $args['id'] );

	$class = $args['class'];
	unset( $args['class'] );

	$attribute = $args['attribute'];
	unset( $args['attribute'] );

	$placeholder = $args['placeholder'];
	unset( $args['placeholder'] );

	$selected = $args['selected'];
	unset( $args['selected'] );

	$chosen = $args['chosen'];
	unset( $args['chosen'] );

	$attribute = (string) $attribute;
	$selected  = ( false !== strpos( $attribute, 'multiple' ) ) ? (array) $selected : $selected;

	if ( $terms && ! is_wp_error( $terms ) ) :

		// For multiple selects, emit a hidden input with the base name (no "[]")
		// before the <select>. When nothing is selected the browser sends only
		// this field, ensuring tax_input[taxonomy] is present in $_POST so
		// WordPress clears the terms instead of leaving them unchanged.
		if ( false !== strpos( $attribute, 'multiple' ) ) {
			$name_str    = (string) $name;
			$hidden_name = ( '[]' === substr( $name_str, -2 ) ) ? substr( $name_str, 0, -2 ) : $name_str;
			printf( '<input type="hidden" name="%s" value="">', esc_attr( $hidden_name ) );
		}

		printf( '<select name="%s" class="postform %s" %s>', esc_attr( $name ), esc_attr( $class . ( $chosen ? ' chosen_select' : '' ) ), ( null !== $placeholder ? 'data-placeholder="' . esc_html( $placeholder ) . '" ' : '' ) . esc_html( $attribute ) );

		if ( strpos( $attribute, 'multiple' ) === false ) :

			if ( $args['show_option_all'] ) :

				printf( '<option value="0">%s</option>', esc_html( $args['show_option_all'] ) );

			endif;

			if ( $args['show_option_none'] ) :

				printf( '<option value="-1">%s</option>', esc_html( $args['show_option_none'] ) );

			endif;

		endif;

		foreach ( $terms as $term ) :
			if ( 'term_id' === $args['values'] ) :
				$this_value = $term->term_id;
			else :
				$this_value = $term->slug;
			endif;
			if ( strpos( $attribute, 'multiple' ) !== false ) :
				$selected_attribute = in_array( $this_value, $selected, true ) ? 'selected' : '';
			else :
				$selected_attribute = selected( $this_value, $selected, false );
			endif;
			echo sprintf( '<option value="%s" %s>%s</option>', esc_attr( $this_value ), $selected_attribute, esc_html( $term->name ) ); // phpcs:ignore
		endforeach;
		print( '</select>' );
		return true;
	else :
		return false;

	endif;
}

/**
 * Match player subs dropdown.
 *
 * @access public
 *
 * @param string $name
 * @param array  $arr
 * @param string $selected
 * @param string $atts
 *
 * @return mixed $output
 */
function wpcm_form_dropdown( $name, $arr = array(), $selected = null, $atts = null ) {

	$output = '<select name="' . esc_attr( $name ) . '" class="' . esc_attr( $name ) . '" id="' . esc_attr( $name ) . '"';

	if ( $atts ) :

		foreach ( $atts as $key => $value ) :

			$output .= ' ' . $key . '="' . esc_attr( $value ) . '"';
		endforeach;
	endif;

	$output .= '>';

	foreach ( $arr as $key => $value ) {

		$output .= '<option' . ( (string) $selected === (string) $key ? ' selected' : '' ) . ' value="' . esc_html( $key ) . '">' . esc_html( $value ) . '</option>';
	}

	$output .= '</select>';

	return $output;
}

/**
 * Calculate age from birth date.
 *
 * @access public
 *
 * @param string $p_str_date
 *
 * @return mixed
 */
function get_age( $p_str_date ) {

	// No date of birth: show nothing rather than fatal on PHP 8.
	if ( ! is_string( $p_str_date ) || ! preg_match( '/^(\d{4})-(\d{1,2})-(\d{1,2})/', $p_str_date, $parts ) ) {
		return '';
	}

	$y = (int) $parts[1];
	$m = str_pad( $parts[2], 2, '0', STR_PAD_LEFT );
	$d = str_pad( $parts[3], 2, '0', STR_PAD_LEFT );

	return( wp_date( 'md' ) < $m . $d ? (int) wp_date( 'Y' ) - $y - 1 : (int) wp_date( 'Y' ) - $y );
}

/**
 * Calculate age from birth date.
 *
 * @access public
 *
 * @param mixed $a
 * @param mixed $b
 *
 * @return mixed
 */
function compare_dates( $a, $b ) {

	if ( $a === $b ) {
		return 0;
	}

	return ( strtotime( $a ) < strtotime( $b ) ) ? -1 : 1;
}

/**
 * Calculate division.
 *
 * @access public
 *
 * @param mixed $a
 * @param mixed $b
 *
 * @return mixed
 */
function wpcm_divide( $a, $b ) {
	// Stats values are floats or numeric strings, so 0.0 and '0' count as zero.
	if ( is_numeric( $b ) && 0.0 !== (float) $b ) {
		$result = ( is_numeric( $a ) ? $a : 0 ) / $b;
	} else {
		$result = 0;
	}
	return $result;
}
