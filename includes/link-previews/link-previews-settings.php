<?php
/**
 * Link Previews: its settings tab (pictures, domains never fetched, the
 * limit while writing).
 *
 * @package Buddy_Extras
 * @since 1.5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Link Previews tab of the settings page.
 *
 * @since 1.5.0
 *
 * @param string $module Module id.
 */
function buddy_extras_link_previews_render_tab( $module ) {
	$name   = BUDDY_EXTRAS_SETTINGS_OPTION;
	$images = (string) buddy_extras_get_setting( 'link_previews_images' );

	$facts          = array(
		__( 'A card is made while a post is written or saved; nothing is fetched while a page is shown.', 'buddy-extras' ),
		__( 'The Pictures choice applies to links previewed from then on; cards made before keep their picture.', 'buddy-extras' ),
		__( 'The author of a post, and anyone who may delete it, can take its card away with Remove preview.', 'buddy-extras' ),
	);
	$images_choices = array(
		'local'  => __( 'Keep a copy on this site (recommended)', 'buddy-extras' ),
		'remote' => __( 'Show the picture from the other site', 'buddy-extras' ),
		'none'   => __( 'No pictures', 'buddy-extras' ),
	);
	?>
	<div class="buddy-extras-admin-stack">
		<?php Buddy_Extras_Settings::render_module_status( $module ); ?>
		<form class="buddy-extras-admin-main" action="options.php" method="post">
			<?php Buddy_Extras_Settings::settings_fields( 'link-previews' ); ?>
			<section class="buddy-extras-admin-card" id="buddy-extras-link-previews-settings" aria-labelledby="buddy-extras-admin-link-previews-title">
				<h2 id="buddy-extras-admin-link-previews-title"><?php esc_html_e( 'Settings', 'buddy-extras' ); ?></h2>
				<p class="buddy-extras-admin-muted"><?php esc_html_e( 'A link in a post gets a card with the linked page\'s picture, title and description. Your site fetches it, under strict rules; members\' browsers never contact the linked site for it.', 'buddy-extras' ); ?></p>

				<fieldset class="buddy-extras-admin-feature buddy-extras-admin-photos-field is-stacked" aria-describedby="buddy-extras-link-previews-images-description">
					<?php Buddy_Extras_Settings::photos_field_intro( 'link_previews_images', __( 'Pictures', 'buddy-extras' ), __( 'A copy keeps your members\' visits private: their browsers never ask the other site for the picture. It is stored in the uploads folder (buddy-extras/link-previews) and deleted with the last post that shows it. Pictures shown from the other site are loaded without telling it which page they are on.', 'buddy-extras' ), '', true ); ?>
					<p class="buddy-extras-admin-control buddy-extras-admin-radios">
						<?php foreach ( $images_choices as $value => $label ) : ?>
							<label><input type="radio" name="<?php echo esc_attr( $name . '[link_previews_images]' ); ?>" value="<?php echo esc_attr( $value ); ?>" <?php checked( $value, $images ); ?> /> <?php echo esc_html( $label ); ?></label>
						<?php endforeach; ?>
					</p>
				</fieldset>

				<div class="buddy-extras-admin-feature buddy-extras-admin-photos-field is-stacked">
					<div>
						<?php Buddy_Extras_Settings::photos_field_intro( 'link_previews_deny', __( 'Never fetch', 'buddy-extras' ), __( 'Domains this site never visits for a preview, one per line (example.com also covers its subdomains). Links to them stay plain links. Private and local addresses are never fetched anyway.', 'buddy-extras' ), '' ); ?>
					</div>
					<p class="buddy-extras-admin-control">
						<textarea id="buddy-extras-link-previews-deny" class="large-text code" rows="5" name="<?php echo esc_attr( $name . '[link_previews_deny]' ); ?>" aria-describedby="buddy-extras-link-previews-deny-description"><?php echo esc_textarea( (string) buddy_extras_get_setting( 'link_previews_deny' ) ); ?></textarea>
					</p>
				</div>

				<div class="buddy-extras-admin-feature buddy-extras-admin-photos-field is-stacked">
					<div>
						<?php Buddy_Extras_Settings::photos_field_intro( 'link_previews_rate_limit', __( 'Previews while writing', 'buddy-extras' ), __( 'How many new links one member may preview in ten minutes while writing. Links already previewed on this site do not count.', 'buddy-extras' ), '' ); ?>
					</div>
					<p class="buddy-extras-admin-control">
						<input type="number" min="1" max="1000" step="1" class="small-text" id="buddy-extras-link-previews-rate-limit" name="<?php echo esc_attr( $name . '[link_previews_rate_limit]' ); ?>" value="<?php echo esc_attr( (string) (int) buddy_extras_get_setting( 'link_previews_rate_limit' ) ); ?>" aria-describedby="buddy-extras-link-previews-rate-limit-description" />
					</p>
				</div>

				<?php Buddy_Extras_Settings::facts( $facts ); ?>
			</section>
			<?php Buddy_Extras_Settings::savebar( __( 'Saves the Link Previews settings. The other pages keep their settings.', 'buddy-extras' ) ); ?>
		</form>
	</div>
	<?php
}
