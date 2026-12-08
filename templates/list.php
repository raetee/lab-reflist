<?php
/**
 * Template for a reference list.
 *
 * To customise it, copy this file to your theme as lab-reflist/list.php and edit the copy.
 *
 * Available in $args:
 * - list_id (int), slug (string), layout ('ol', 'ul' or 'p'), total (int, number of references);
 * - heading ('h2' to 'h6'): the element for year headings;
 * - visible, hidden: arrays of groups. "hidden" holds the references behind the "Show all" toggle.
 *   Each group: year (int, or null when not grouping by year), start (number of its first reference),
 *   items (array of reference HTML, already escaped);
 * - search_url (string, empty when the "View full search" link is off), search_text (string).
 *
 * @package LabReflist
 */

defined( 'ABSPATH' ) || exit;

$labrl_heading = isset( $args['heading'] ) && in_array( $args['heading'], array( 'h2', 'h3', 'h4', 'h5', 'h6' ), true ) ? $args['heading'] : 'h3';
$labrl_layout  = in_array( $args['layout'], array( 'ol', 'ul', 'p' ), true ) ? $args['layout'] : 'ol';
?>
<div class="labrl-list labrl-list--<?php echo esc_attr( $labrl_layout ); ?>" data-list="<?php echo esc_attr( $args['slug'] ); ?>">
	<?php if ( 0 === $args['total'] ) : ?>
		<p class="labrl-empty"><?php esc_html_e( 'No references to show.', 'lab-reflist' ); ?></p>
	<?php endif; ?>
	<?php foreach ( array( 'visible', 'hidden' ) as $labrl_part ) : ?>
		<?php
		if ( array() === $args[ $labrl_part ] ) {
			continue;
		}
		?>
		<?php if ( 'hidden' === $labrl_part ) : ?>
			<details class="labrl-more">
				<?php /* translators: %s: total number of references. */ ?>
				<summary><?php echo esc_html( sprintf( __( 'Show all (%s)', 'lab-reflist' ), number_format_i18n( $args['total'] ) ) ); ?></summary>
		<?php endif; ?>
		<?php foreach ( $args[ $labrl_part ] as $labrl_group ) : ?>
			<?php if ( null !== $labrl_group['year'] ) : ?>
				<<?php echo esc_attr( $labrl_heading ); ?> class="labrl-year-heading"><?php echo esc_html( (string) $labrl_group['year'] ); ?></<?php echo esc_attr( $labrl_heading ); ?>>
			<?php endif; ?>
			<?php if ( 'p' === $labrl_layout ) : ?>
				<?php foreach ( $labrl_group['items'] as $labrl_item ) : ?>
					<p class="labrl-ref"><?php echo wp_kses_post( $labrl_item ); ?></p>
				<?php endforeach; ?>
			<?php else : ?>
				<<?php echo esc_attr( $labrl_layout ); ?> class="labrl-items"<?php echo 'ol' === $labrl_layout && $labrl_group['start'] > 1 ? ' start="' . esc_attr( (string) $labrl_group['start'] ) . '"' : ''; ?>>
					<?php foreach ( $labrl_group['items'] as $labrl_item ) : ?>
						<li class="labrl-ref"><?php echo wp_kses_post( $labrl_item ); ?></li>
					<?php endforeach; ?>
				</<?php echo esc_attr( $labrl_layout ); ?>>
			<?php endif; ?>
		<?php endforeach; ?>
		<?php if ( 'hidden' === $labrl_part ) : ?>
			</details>
		<?php endif; ?>
	<?php endforeach; ?>
	<?php if ( '' !== $args['search_url'] ) : ?>
		<p class="labrl-search-link"><a href="<?php echo esc_url( $args['search_url'] ); ?>"><?php echo esc_html( $args['search_text'] ); ?></a></p>
	<?php endif; ?>
</div>
