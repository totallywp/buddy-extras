<?php
/**
 * Link Previews: its settings tab (pictures, domains never fetched, the
 * limit while writing).
 *
 * @package CommunityKit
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
function communitykit_link_previews_render_tab( $module ) {
	$name   = COMMUNITYKIT_SETTINGS_OPTION;
	$images = (string) communitykit_get_setting( 'link_previews_images' );

	$facts          = array(
		__( 'A card is made while a post is written or saved; nothing is fetched while a page is shown.', 'communitykit-for-buddypress' ),
		__( 'The Pictures choice applies to links previewed from then on; cards made before keep their picture.', 'communitykit-for-buddypress' ),
		__( 'The author of a post, and anyone who may delete it, can take its card away with Remove preview.', 'communitykit-for-buddypress' ),
	);
	$images_choices = array(
		'local'  => __( 'Keep a copy on this site (recommended)', 'communitykit-for-buddypress' ),
		'remote' => __( 'Show the picture from the other site', 'communitykit-for-buddypress' ),
		'none'   => __( 'No pictures', 'communitykit-for-buddypress' ),
	);
	?>
	<div class="communitykit-admin-stack">
		<?php CommunityKit_Settings::render_module_status( $module ); ?>
		<form class="communitykit-admin-main" action="options.php" method="post">
			<?php CommunityKit_Settings::settings_fields( 'link-previews' ); ?>
			<section class="communitykit-admin-card" id="communitykit-link-previews-settings" aria-labelledby="communitykit-admin-link-previews-title">
				<h2 id="communitykit-admin-link-previews-title"><?php esc_html_e( 'Settings', 'communitykit-for-buddypress' ); ?></h2>
				<p class="communitykit-admin-muted"><?php esc_html_e( 'A link in a post gets a card with the linked page\'s picture, title and description. Your site fetches it, under strict rules; members\' browsers never contact the linked site for it.', 'communitykit-for-buddypress' ); ?></p>

				<fieldset class="communitykit-admin-feature communitykit-admin-photos-field is-stacked" aria-describedby="communitykit-link-previews-images-description">
					<?php CommunityKit_Settings::photos_field_intro( 'link_previews_images', __( 'Pictures', 'communitykit-for-buddypress' ), __( 'A copy keeps your members\' visits private: their browsers never ask the other site for the picture. It is stored in the uploads folder (communitykit/link-previews) and deleted with the last post that shows it. Pictures shown from the other site are loaded without telling it which page they are on.', 'communitykit-for-buddypress' ), '', true ); ?>
					<p class="communitykit-admin-control communitykit-admin-radios">
						<?php foreach ( $images_choices as $value => $label ) : ?>
							<label><input type="radio" name="<?php echo esc_attr( $name . '[link_previews_images]' ); ?>" value="<?php echo esc_attr( $value ); ?>" <?php checked( $value, $images ); ?> /> <?php echo esc_html( $label ); ?></label>
						<?php endforeach; ?>
					</p>
				</fieldset>

				<div class="communitykit-admin-feature communitykit-admin-photos-field is-stacked">
					<div>
						<?php CommunityKit_Settings::photos_field_intro( 'link_previews_deny', __( 'Never fetch', 'communitykit-for-buddypress' ), __( 'Domains this site never visits for a preview, one per line (example.com also covers its subdomains). Links to them stay plain links. Private and local addresses are never fetched anyway.', 'communitykit-for-buddypress' ), '' ); ?>
					</div>
					<p class="communitykit-admin-control">
						<textarea id="communitykit-link-previews-deny" class="large-text code" rows="5" name="<?php echo esc_attr( $name . '[link_previews_deny]' ); ?>" aria-describedby="communitykit-link-previews-deny-description"><?php echo esc_textarea( (string) communitykit_get_setting( 'link_previews_deny' ) ); ?></textarea>
					</p>
				</div>

				<div class="communitykit-admin-feature communitykit-admin-photos-field is-stacked">
					<div>
						<?php CommunityKit_Settings::photos_field_intro( 'link_previews_rate_limit', __( 'Previews while writing', 'communitykit-for-buddypress' ), __( 'How many new links one member may preview in ten minutes while writing. Links already previewed on this site do not count.', 'communitykit-for-buddypress' ), '' ); ?>
					</div>
					<p class="communitykit-admin-control">
						<input type="number" min="1" max="1000" step="1" class="small-text" id="communitykit-link-previews-rate-limit" name="<?php echo esc_attr( $name . '[link_previews_rate_limit]' ); ?>" value="<?php echo esc_attr( (string) (int) communitykit_get_setting( 'link_previews_rate_limit' ) ); ?>" aria-describedby="communitykit-link-previews-rate-limit-description" />
					</p>
				</div>

				<?php CommunityKit_Settings::facts( $facts ); ?>
			</section>
			<?php CommunityKit_Settings::savebar( __( 'Saves the Link Previews settings. The other pages keep their settings.', 'communitykit-for-buddypress' ) ); ?>
		</form>
	</div>
	<?php
}
