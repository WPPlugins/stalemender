<?php
/**
 * Dashboard widget.
 *
 * @package Stalemender
 * @var array $stalemender_summary
 * @var array $stalemender_items
 * @var array $stalemender_labels
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="stalemender-widget">
	<?php if ( 0 === $stalemender_summary['total'] ) : ?>
		<p><?php esc_html_e( 'No audit yet.', 'stalemender' ); ?> <a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=stalemender' ) ); ?>"><?php esc_html_e( 'Run the first audit', 'stalemender' ); ?></a></p>
	<?php else : ?>
		<div class="stalemender-widget-bands">
			<?php foreach ( $stalemender_summary['bands'] as $stalemender_band => $stalemender_count ) : ?>
				<a class="stalemender-band stalemender-band-<?php echo esc_attr( $stalemender_band ); ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=stalemender-audit&band=' . $stalemender_band ) ); ?>">
					<strong><?php echo esc_html( number_format_i18n( $stalemender_count ) ); ?></strong>
					<span><?php echo esc_html( $stalemender_labels[ $stalemender_band ] ?? $stalemender_band ); ?></span>
				</a>
			<?php endforeach; ?>
		</div>
		<p class="stalemender-widget-avg">
			<?php
			/* translators: %s: score */
			printf( esc_html__( 'Average freshness: %s / 100', 'stalemender' ), '<strong>' . esc_html( (string) $stalemender_summary['avg'] ) . '</strong>' );
			?>
		</p>
		<ol class="stalemender-widget-list">
			<?php foreach ( $stalemender_items as $stalemender_item ) : ?>
				<li>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=stalemender-audit&post=' . (int) $stalemender_item['post_id'] ) ); ?>"><?php echo esc_html( $stalemender_item['post_title'] ); ?></a>
					<span class="stalemender-score stalemender-score-<?php echo esc_attr( $stalemender_item['band'] ); ?>"><?php echo esc_html( (string) $stalemender_item['score'] ); ?></span>
					<?php if ( $stalemender_item['reasons'] ) : ?>
						<div class="stalemender-reasons"><?php echo esc_html( implode( ' · ', $stalemender_item['reasons'] ) ); ?></div>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ol>
		<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=stalemender-audit' ) ); ?>"><?php esc_html_e( 'Open the full audit →', 'stalemender' ); ?></a></p>
	<?php endif; ?>
</div>
