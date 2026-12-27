<?php
/**
 * A member's profile as someone sees it who may not open it (Member Privacy,
 * docs/features/member-privacy.md): BuddyPress's own header with the name,
 * the picture, a sentence and the friendship button, and nothing else. The
 * ids and classes are those of the template packs' headers, so themes style
 * it as they style a profile.
 *
 * Override it as members/single/closed-profile.php in a theme's buddypress
 * folder.
 *
 * @package CommunityKit
 * @since 1.6.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$communitykit_classic = communitykit_buddy_classic_theme_active();
// Buddy Classic's own header shows no cover image, whatever BuddyPress says.
$communitykit_cover   = ! $communitykit_classic && bp_displayed_user_use_cover_image_header();
$communitykit_nouveau = communitykit_is_nouveau();
?>
<?php if ( ! $communitykit_nouveau ) : // Nouveau puts its own box around the page. ?>
<div id="buddypress">
<?php endif; ?>

	<div id="item-header" role="complementary" class="communitykit-closed-header users-header single-headers" data-bp-item-id="<?php echo esc_attr( (string) bp_displayed_user_id() ); ?>" data-bp-item-component="members">

		<?php if ( $communitykit_cover ) : ?>
		<div id="cover-image-container">
			<div id="header-cover-image"></div>
			<div id="item-header-cover-image">
		<?php endif; ?>

				<div id="item-header-avatar">
					<?php bp_displayed_user_avatar( 'type=full' ); ?>
				</div><!-- #item-header-avatar -->

				<div id="item-header-content">
					<?php if ( bp_is_active( 'activity' ) && bp_activity_do_mentions() ) : ?>
						<h2 class="user-nicename">@<?php bp_displayed_user_mentionname(); ?></h2>
					<?php endif; ?>

					<p class="communitykit-closed-text"><?php echo esc_html( communitykit_member_privacy_closed_text( (int) bp_displayed_user_id() ) ); ?></p>

					<?php if ( $communitykit_nouveau ) : ?>
						<?php communitykit_member_privacy_closed_buttons(); ?>
					<?php elseif ( ! $communitykit_classic ) : ?>
						<div id="item-buttons"><?php communitykit_member_privacy_closed_buttons(); ?></div><!-- #item-buttons -->
					<?php endif; ?>
				</div><!-- #item-header-content -->

				<?php if ( $communitykit_classic ) : // Where this theme has them. ?>
					<div id="item-buttons" class="profile"><?php communitykit_member_privacy_closed_buttons(); ?></div><!-- #item-buttons -->
				<?php endif; ?>

		<?php if ( $communitykit_cover ) : ?>
			</div><!-- #item-header-cover-image -->
		</div><!-- #cover-image-container -->
		<?php endif; ?>

	</div><!-- #item-header -->

	<?php
	if ( $communitykit_nouveau ) {
		bp_nouveau_template_notices();
	} else {
		?>
		<div id="template-notices" role="alert" aria-atomic="true">
			<?php
			/** This action is documented in bp-templates/bp-legacy/buddypress/activity/index.php */
			do_action( 'template_notices' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Fires BuddyPress's own action, as its member templates do.
			?>
		</div>
		<?php
	}
	?>

<?php if ( ! $communitykit_nouveau ) : ?>
</div><!-- #buddypress -->
<?php endif; ?>
