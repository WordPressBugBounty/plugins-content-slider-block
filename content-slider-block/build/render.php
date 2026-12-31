<?php
if ( !defined( 'ABSPATH' ) ) { exit; }

$csbSliderId = wp_unique_id( 'csbContentSlider-' );
$csbAttributes = \CSBSanitizer::attributes( $attributes ?? [] );
?>
<div
	<?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_block_wrapper_attributes() is properly escaped ?>
	<?php echo get_block_wrapper_attributes(); ?>
	id='<?php echo esc_attr( $csbSliderId ); ?>' 
	data-attributes='<?php echo esc_attr( wp_json_encode( $csbAttributes, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) ); ?>'
></div>