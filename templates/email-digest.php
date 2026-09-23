<?php
/**
 * Weekly digest email.
 *
 * @package Stalemender
 * @var array $stalemender_data
 */

defined( 'ABSPATH' ) || exit;

$stalemender_s = $stalemender_data['summary'];
?>
<!DOCTYPE html>
<html>
<head><meta charset="utf-8"></head>
<body style="font-family:-apple-system,Segoe UI,Roboto,sans-serif;color:#1e1e1e;background:#f6f7f7;margin:0;padding:24px;">
<div style="max-width:640px;margin:0 auto;background:#fff;border-radius:8px;padding:24px;">
	<h1 style="font-size:20px;margin:0 0 8px;"><?php esc_html_e( 'Stalemender weekly digest', 'stalemender' ); ?></h1>
	<p style="margin:0 0 16px;color:#50575e;"><?php echo esc_html( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ); ?></p>
	<p style="font-size:16px;margin:0 0 16px;">
		<?php
		/* translators: 1: average score, 2: total posts */
		printf( esc_html__( 'Average freshness score: %1$s across %2$s posts.', 'stalemender' ), '<strong>' . esc_html( null === $stalemender_s['avg'] ? '–' : (string) $stalemender_s['avg'] ) . '</strong>', esc_html( number_format_i18n( $stalemender_s['total'] ) ) );
		if ( null !== $stalemender_data['delta'] ) {
			echo ' ';
			/* translators: %s: signed delta */
			printf( esc_html__( '(%s since the previous audit)', 'stalemender' ), esc_html( ( $stalemender_data['delta'] >= 0 ? '+' : '' ) . $stalemender_data['delta'] ) );
		}
		?>
	</p>
	<table style="border-collapse:collapse;width:100%;margin-bottom:20px;">
		<tr>
			<?php foreach ( $stalemender_s['bands'] as $stalemender_band => $stalemender_count ) : ?>
				<td style="padding:8px;border:1px solid #dcdcde;text-align:center;">
					<div style="font-size:22px;font-weight:600;"><?php echo esc_html( number_format_i18n( $stalemender_count ) ); ?></div>
					<div style="color:#50575e;font-size:12px;"><?php echo esc_html( $stalemender_data['labels'][ $stalemender_band ] ?? $stalemender_band ); ?></div>
				</td>
			<?php endforeach; ?>
		</tr>
	</table>
	<h2 style="font-size:16px;margin:0 0 8px;"><?php esc_html_e( 'Refresh next', 'stalemender' ); ?></h2>
	<ol style="padding-left:20px;margin:0 0 20px;">
		<?php foreach ( $stalemender_data['items'] as $stalemender_item ) : ?>
			<li style="margin-bottom:6px;">
				<a href="<?php echo esc_url( get_edit_post_link( $stalemender_item['post_id'], 'raw' ) ); ?>" style="color:#2271b1;"><?php echo esc_html( $stalemender_item['post_title'] ); ?></a>
				<span style="color:#50575e;">— <?php echo esc_html( $stalemender_item['score'] ); ?>/100<?php echo $stalemender_item['reasons'] ? ' · ' . esc_html( implode( ', ', $stalemender_item['reasons'] ) ) : ''; ?></span>
			</li>
		<?php endforeach; ?>
	</ol>
	<p><a href="<?php echo esc_url( $stalemender_data['url'] ); ?>" style="display:inline-block;background:#2271b1;color:#fff;padding:8px 14px;border-radius:4px;text-decoration:none;"><?php esc_html_e( 'Open the audit', 'stalemender' ); ?></a></p>
	<p style="color:#787c82;font-size:12px;margin-top:24px;"><?php esc_html_e( 'You receive this because the weekly digest is enabled in Stalemender → Settings → Email digest.', 'stalemender' ); ?></p>
</div>
</body>
</html>
