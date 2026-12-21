<?php
/**
 * Profile & Group Tabs: the order of the tabs on member profiles (with
 * their sub-tabs), in groups and in the Toolbar's account menu, and the tab
 * a profile or a group opens on. Replaces the BuddyPress Reorder Tabs plugin
 * (BuddyBoss, bp-reorder-tabs 2.0.1).
 *
 * The order is stored in the option buddy_extras_tabs (see
 * buddy_extras_tabs_get_config()), as lists of tab keys: a profile tab's key
 * is the id of the BuddyPress component that adds it (xprofile for
 * "Profile", activity, friends, forums for bbPress, ...), falling back to
 * its slug for tabs without one, and `photos` for Extras' Photos tab
 * whatever its slug; a group tab's key is its slug (BuddyPress keeps the
 * slugs of group tabs fixed and only changes their addresses), again
 * `photos` for the Photos tab; sub-tabs are keyed by their slug. So a
 * changed Photos slug, or a renamed BuddyPress address, keeps the order.
 * A stored key that is a tab's slug instead (the old plugin stored slugs)
 * still matches it.
 *
 * Tabs the stored order doesn't know (a plugin activated later) keep their
 * place relative to the known ones (buddy_extras_tabs_merge_order()); stored
 * tabs that are gone are skipped and come back in their place.
 *
 * The functions without "apply" or "record" in their name have no side
 * effects and are loaded whenever BuddyPress is active (the settings page
 * and the copy from the old plugin use them); the hooks are added by
 * buddy_extras_tabs_setup(), while the module is on.
 *
 * @package Buddy_Extras
 * @since 1.2.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Option with the tab order, the default tabs and the Toolbar switch.
 */
const BUDDY_EXTRAS_TABS_OPTION = 'bc_extras_tabs';

/**
 * Option with the tabs seen on the site (labels and their natural order),
 * for the settings page: not autoloaded.
 */
const BUDDY_EXTRAS_TABS_SEEN_OPTION = 'bc_extras_tabs_seen';

/**
 * The stored configuration with nothing set: no order (BuddyPress's own),
 * no default tabs (BuddyPress's own), and the Toolbar follows the order
 * (as in the old plugin).
 *
 * @since 1.2.0
 *
 * @return array{profile: array{order: string[], subnavs: array<string, string[]>, default: string}, groups: array{order: string[], default: string}, toolbar: bool}
 */
function buddy_extras_tabs_default_config() {
	return array(
		'profile' => array(
			'order'   => array(),
			'subnavs' => array(),
			'default' => '',
		),
		'groups'  => array(
			'order'   => array(),
			'default' => '',
		),
		'toolbar' => true,
	);
}

/**
 * Cleans a tab key: lower-case letters, digits, hyphens and underscores
 * (component ids and slugs).
 *
 * @since 1.2.0
 *
 * @param mixed $key Raw key.
 * @return string
 */
function buddy_extras_tabs_clean_key( $key ) {
	return is_scalar( $key ) ? sanitize_key( (string) $key ) : '';
}

/**
 * Cleans a list of tab keys: known characters only, no blanks, no repeats,
 * at most 100.
 *
 * @since 1.2.0
 *
 * @param mixed $keys Raw list.
 * @return string[]
 */
function buddy_extras_tabs_clean_keys( $keys ) {
	$clean = array();
	foreach ( (array) $keys as $key ) {
		$key = buddy_extras_tabs_clean_key( $key );
		if ( '' !== $key && ! in_array( $key, $clean, true ) ) {
			$clean[] = $key;
		}
	}

	return array_slice( $clean, 0, 100 );
}

/**
 * Cleans a whole configuration (the settings form, the copy from the old
 * plugin, or a value read back), completing it with the defaults.
 *
 * @since 1.2.0
 *
 * @param mixed $value Raw value.
 * @return array See buddy_extras_tabs_default_config().
 */
function buddy_extras_tabs_sanitize_config( $value ) {
	$value  = is_array( $value ) ? $value : array();
	$config = buddy_extras_tabs_default_config();

	$profile = isset( $value['profile'] ) && is_array( $value['profile'] ) ? $value['profile'] : array();
	$groups  = isset( $value['groups'] ) && is_array( $value['groups'] ) ? $value['groups'] : array();

	$config['profile']['order']   = buddy_extras_tabs_clean_keys( $profile['order'] ?? array() );
	$config['profile']['default'] = buddy_extras_tabs_clean_key( $profile['default'] ?? '' );
	foreach ( (array) ( $profile['subnavs'] ?? array() ) as $parent => $subnavs ) {
		$parent = buddy_extras_tabs_clean_key( $parent );
		$keys   = buddy_extras_tabs_clean_keys( $subnavs );
		if ( '' !== $parent && $keys ) {
			$config['profile']['subnavs'][ $parent ] = $keys;
		}
	}
	$config['groups']['order']   = buddy_extras_tabs_clean_keys( $groups['order'] ?? array() );
	$config['groups']['default'] = buddy_extras_tabs_clean_key( $groups['default'] ?? '' );
	$config['toolbar']           = array_key_exists( 'toolbar', $value ) ? ! empty( $value['toolbar'] ) : true;

	return $config;
}

/**
 * The stored configuration (option bc_extras_tabs), cleaned and completed:
 * `profile` (`order`: top-level profile tab keys in order; `subnavs`: parent
 * key => sub-tab slugs in order; `default`: the key of the tab a profile
 * opens on, '' for BuddyPress's choice), `groups` (`order`, `default`) and
 * `toolbar` (whether the Toolbar's account menu follows the order).
 *
 * @since 1.2.0
 *
 * @return array See buddy_extras_tabs_default_config().
 */
function buddy_extras_tabs_get_config() {
	return buddy_extras_tabs_sanitize_config( get_option( BUDDY_EXTRAS_TABS_OPTION, array() ) );
}

/**
 * Puts tabs in the stored order. Tabs the order doesn't know keep their
 * place relative to the known ones: each follows the known tab before it
 * in the natural order (or comes first when no known tab is before it).
 * Stored keys that aren't there are skipped.
 *
 * Example: natural a b X c Y, stored c a b: X follows b, Y follows c,
 * result c Y a b X.
 *
 * @since 1.2.0
 *
 * @param string[] $natural Keys in their natural order.
 * @param string[] $saved   Stored order.
 * @return string[] Every key of $natural, once.
 */
function buddy_extras_tabs_merge_order( $natural, $saved ) {
	$natural = array_values( array_unique( array_map( 'strval', (array) $natural ) ) );
	$known   = array_values( array_intersect( array_values( array_unique( array_map( 'strval', (array) $saved ) ) ), $natural ) );
	$is_kn   = array_flip( $known );
	$lead    = array();
	$after   = array_fill_keys( $known, array() );
	$anchor  = null;

	foreach ( $natural as $key ) {
		if ( isset( $is_kn[ $key ] ) ) {
			$anchor = $key;
		} elseif ( null === $anchor ) {
			$lead[] = $key;
		} else {
			$after[ $anchor ][] = $key;
		}
	}

	$order = $lead;
	foreach ( $known as $key ) {
		$order[] = $key;
		foreach ( $after[ $key ] as $follower ) {
			$order[] = $follower;
		}
	}

	return $order;
}

/**
 * Adds the keys of a newly seen natural order to a known one: each new key
 * goes after the key before it in the new order (or first).
 *
 * @since 1.2.0
 *
 * @param string[] $known Known keys, in order.
 * @param string[] $seen  Keys just seen, in their natural order.
 * @return string[]
 */
function buddy_extras_tabs_union_order( $known, $seen ) {
	$order    = array_values( array_unique( array_map( 'strval', (array) $known ) ) );
	$previous = null;

	foreach ( array_map( 'strval', (array) $seen ) as $key ) {
		if ( ! in_array( $key, $order, true ) ) {
			$at = null === $previous ? 0 : (int) array_search( $previous, $order, true ) + 1;
			array_splice( $order, $at, 0, array( $key ) );
		}
		$previous = $key;
	}

	return $order;
}

/**
 * Replaces stored keys that are a tab's slug by that tab's key (the old
 * plugin stored slugs; a component id may differ from its slug).
 *
 * @since 1.2.0
 *
 * @param string[]              $saved      Stored keys.
 * @param array<string, string> $slug_to_key Slug => key of the tabs present.
 * @return string[]
 */
function buddy_extras_tabs_normalize_saved( $saved, $slug_to_key ) {
	$keys = array_values( $slug_to_key );
	$out  = array();

	foreach ( (array) $saved as $key ) {
		$key = (string) $key;
		if ( ! in_array( $key, $keys, true ) && isset( $slug_to_key[ $key ] ) ) {
			$key = $slug_to_key[ $key ];
		}
		if ( ! in_array( $key, $out, true ) ) {
			$out[] = $key;
		}
	}

	return $out;
}

/**
 * Whether a tab is the Photos tab (its slug is the "Photos slug", which can
 * change, or the one of the plugin that runs Photos).
 *
 * @since 1.2.0
 *
 * @param string $slug      Tab slug.
 * @param string $component Component id, or ''.
 * @return bool
 */
function buddy_extras_tabs_is_photos( $slug, $component = '' ) {
	if ( ! buddy_extras_is_module_active( 'photos' ) ) {
		return false;
	}

	$photos = buddy_extras_photos_tab_slug();

	return $photos === $slug || ( '' !== $component && $photos === $component );
}

/**
 * The key of a profile tab (a primary nav item of a member): its
 * component's id, else its slug; `photos` for the Photos tab.
 *
 * @since 1.2.0
 *
 * @param object $item BuddyPress nav item (slug, component_id).
 * @return string
 */
function buddy_extras_tabs_profile_key( $item ) {
	$slug      = isset( $item->slug ) ? (string) $item->slug : '';
	$component = isset( $item->component_id ) ? (string) $item->component_id : '';

	if ( buddy_extras_tabs_is_photos( $slug, $component ) ) {
		return 'photos';
	}

	return buddy_extras_tabs_clean_key( '' !== $component && 'members' !== $component ? $component : $slug );
}

/**
 * The key of a group tab: its slug; `photos` for the Photos tab.
 *
 * @since 1.2.0
 *
 * @param object $item BuddyPress nav item (slug).
 * @return string
 */
function buddy_extras_tabs_group_key( $item ) {
	$slug = isset( $item->slug ) ? (string) $item->slug : '';

	return buddy_extras_tabs_is_photos( $slug ) ? 'photos' : buddy_extras_tabs_clean_key( $slug );
}

/**
 * A tab's name as plain text, without the count BuddyPress puts in a span.
 *
 * @since 1.2.0
 *
 * @param string $name Nav item name (HTML).
 * @return string
 */
function buddy_extras_tabs_label( $name ) {
	$name = (string) preg_replace( '#<span\b[^>]*>.*?</span>#is', '', (string) $name );

	return trim( html_entity_decode( wp_strip_all_tags( $name ), ENT_QUOTES, 'UTF-8' ) );
}

/**
 * The nav items of a BP_Core_Nav result (false when there are none).
 *
 * @since 1.2.0
 * @access private
 *
 * @param mixed $items Result of get_primary() or get_secondary().
 * @return object[]
 */
function buddy_extras_tabs_nav_items( $items ) {
	return is_array( $items ) ? array_values( array_filter( $items, 'is_object' ) ) : array();
}

/**
 * Sorts nav items by their natural (BuddyPress) position, remembered the
 * first time each is seen in this request, so applying the order twice
 * gives the same result.
 *
 * @since 1.2.0
 * @access private
 *
 * @param object[] $items Nav items.
 * @param string   $scope Where they are (profile, profile/{parent}, group).
 * @return object[] The same items, in natural order.
 */
function buddy_extras_tabs_natural_sort( $items, $scope ) {
	static $positions = array();

	$list = array();
	$i    = 0;
	foreach ( (array) $items as $item ) {
		$id = $scope . '/' . $item->slug;
		if ( ! isset( $positions[ $id ] ) ) {
			$positions[ $id ] = isset( $item->position ) ? (int) $item->position : 99;
		}
		$list[] = array( $positions[ $id ], $i++, $item );
	}

	usort(
		$list,
		function ( $a, $b ) {
			return $a[0] === $b[0] ? $a[1] - $b[1] : $a[0] - $b[0];
		}
	);

	return array_map(
		function ( $entry ) {
			return $entry[2];
		},
		$list
	);
}

/*
 * ---------------------------------------------------------------------------
 * Hooks (the module is on)
 * ---------------------------------------------------------------------------
 */

/**
 * Hooks the module. Called on bp_include while it is active.
 *
 * @since 1.2.0
 */
function buddy_extras_tabs_setup() {
	add_action( 'bp_setup_nav', 'buddy_extras_tabs_apply_profile_order', 1000 );
	add_action( 'bp_screens', 'buddy_extras_tabs_apply_on_screens', 101 );
	add_action( 'wp_before_admin_bar_render', 'buddy_extras_tabs_apply_toolbar', 9999 );
	add_action( 'bp_setup_canonical_stack', 'buddy_extras_tabs_before_canonical_stack', 9 );
	add_action( 'bp_setup_canonical_stack', 'buddy_extras_tabs_default_profile_tab', 11 );
	add_filter( 'bp_groups_default_extension', 'buddy_extras_tabs_default_group_tab' );
	add_action( 'bp_screens', 'buddy_extras_tabs_missing_group_default', 1 );
	// The order set here wins over the Nouveau template pack's own.
	add_filter( 'bp_after_nouveau_appearance_settings_parse_args', 'buddy_extras_tabs_unset_nouveau_order' );
}

/**
 * Applies the order on BuddyPress screens: the profile again (for tabs added
 * after bp_setup_nav), the group's tabs, and records what was seen for the
 * settings page.
 *
 * @since 1.2.0
 */
function buddy_extras_tabs_apply_on_screens() {
	buddy_extras_tabs_apply_profile_order( true );
	buddy_extras_tabs_apply_group_order( true );
}

/**
 * Sets the positions of the member's profile tabs and sub-tabs.
 *
 * @since 1.2.0
 *
 * @param bool $record Whether to record the tabs for the settings page.
 */
function buddy_extras_tabs_apply_profile_order( $record = false ) {
	$bp = buddypress();
	if ( empty( $bp->members->nav ) ) {
		return;
	}

	$primary = $bp->members->nav->get_primary();
	if ( ! $primary ) {
		return;
	}

	$config      = buddy_extras_tabs_get_config();
	$items       = array();
	$slug_to_key = array();
	foreach ( buddy_extras_tabs_natural_sort( $primary, 'profile' ) as $item ) {
		$key                        = buddy_extras_tabs_profile_key( $item );
		$items[ $key ]              = $item;
		$slug_to_key[ $item->slug ] = $key;
	}

	// The natural order as first recorded on the site, so profiles and the
	// Toolbar agree where BuddyPress's positions tie (bbPress's Forums and
	// Photos are both 80) and the request decides.
	$natural = array_keys( $items );
	$seen    = buddy_extras_tabs_get_seen();
	$natural = array_values( array_intersect( buddy_extras_tabs_union_order( $seen['profile_natural'], $natural ), $natural ) );
	$order   = buddy_extras_tabs_merge_order( $natural, buddy_extras_tabs_normalize_saved( $config['profile']['order'], $slug_to_key ) );

	if ( $config['profile']['order'] ) {
		foreach ( $order as $i => $key ) {
			$bp->members->nav->edit_nav( array( 'position' => ( $i + 1 ) * 10 ), $items[ $key ]->slug );
		}
	}

	$subnav_record = array();
	foreach ( $items as $key => $item ) {
		$secondary = $bp->members->nav->get_secondary( array( 'parent_slug' => $item->slug ) );
		if ( ! $secondary ) {
			continue;
		}
		$subs = array();
		foreach ( buddy_extras_tabs_natural_sort( $secondary, 'profile/' . $item->slug ) as $sub ) {
			$subs[ buddy_extras_tabs_clean_key( $sub->slug ) ] = $sub;
		}
		$subnav_record[ $key ] = $subs;

		$saved = $config['profile']['subnavs'][ $key ] ?? ( $config['profile']['subnavs'][ $item->slug ] ?? array() );
		if ( ! $saved ) {
			continue;
		}
		foreach ( buddy_extras_tabs_merge_order( array_keys( $subs ), $saved ) as $i => $sub_key ) {
			$bp->members->nav->edit_nav( array( 'position' => ( $i + 1 ) * 10 ), $subs[ $sub_key ]->slug, $item->slug );
		}
	}

	if ( $record ) {
		buddy_extras_tabs_record_seen( 'profile', $items, $subnav_record );
	}
}

/**
 * Sets the positions of the current group's tabs.
 *
 * @since 1.2.0
 *
 * @param bool $record Whether to record the tabs for the settings page.
 */
function buddy_extras_tabs_apply_group_order( $record = false ) {
	if ( ! bp_is_active( 'groups' ) || ! bp_is_group() || ! bp_is_single_item() || bp_displayed_user_id() ) {
		return;
	}

	$bp         = buddypress();
	$group_slug = (string) bp_get_current_group_slug();
	if ( '' === $group_slug || empty( $bp->groups->nav ) ) {
		return;
	}

	$secondary = $bp->groups->nav->get_secondary( array( 'parent_slug' => $group_slug ) );
	if ( ! $secondary ) {
		return;
	}

	$items       = array();
	$slug_to_key = array();
	foreach ( buddy_extras_tabs_natural_sort( $secondary, 'group' ) as $item ) {
		$key                        = buddy_extras_tabs_group_key( $item );
		$items[ $key ]              = $item;
		$slug_to_key[ $item->slug ] = $key;
	}

	$config = buddy_extras_tabs_get_config();
	if ( $config['groups']['order'] ) {
		$order = buddy_extras_tabs_merge_order( array_keys( $items ), buddy_extras_tabs_normalize_saved( $config['groups']['order'], $slug_to_key ) );
		foreach ( $order as $i => $key ) {
			$bp->groups->nav->edit_nav( array( 'position' => ( $i + 1 ) * 10 ), $items[ $key ]->slug, $group_slug );
		}
	}

	if ( $record ) {
		buddy_extras_tabs_record_seen( 'groups', $items );
	}
}

/**
 * Records the tabs seen on the site, for the settings page: their names and
 * their natural order. Written only when something is new or renamed, so
 * normally never; only for logged-in members (who see the most tabs on
 * their own profile) and not in AJAX requests.
 *
 * @since 1.2.0
 * @access private
 *
 * @param string                               $scope   profile or groups.
 * @param array<string, object>                $items   Key => nav item, in natural order.
 * @param array<string, array<string, object>> $subnavs Parent key => (slug => nav item), in natural order.
 */
function buddy_extras_tabs_record_seen( $scope, $items, $subnavs = array() ) {
	if ( ! is_user_logged_in() || wp_doing_ajax() || ( 'profile' === $scope && ! bp_is_my_profile() && ! buddy_extras_current_user_is_admin() ) ) {
		return;
	}

	$seen    = buddy_extras_tabs_get_seen();
	$before  = $seen;
	$entries = $seen[ $scope ];

	foreach ( $items as $key => $item ) {
		$entry = array(
			'label' => buddy_extras_tabs_label( (string) $item->name ),
			'slug'  => (string) $item->slug,
		);
		if ( '' === $entry['label'] ) {
			$entry['label'] = $entry['slug'];
		}
		if ( 'profile' === $scope ) {
			$known_subs = isset( $entries[ $key ]['subnavs'] ) ? (array) $entries[ $key ]['subnavs'] : array();
			$sub_labels = array();
			foreach ( $subnavs[ $key ] ?? array() as $sub_key => $sub ) {
				$label                  = buddy_extras_tabs_label( (string) $sub->name );
				$sub_labels[ $sub_key ] = '' !== $label ? $label : (string) $sub->slug;
			}
			$merged = array();
			foreach ( buddy_extras_tabs_union_order( array_keys( $known_subs ), array_keys( $sub_labels ) ) as $sub_key ) {
				$merged[ $sub_key ] = $sub_labels[ $sub_key ] ?? $known_subs[ $sub_key ];
			}
			$entry['subnavs'] = $merged;
		}
		$entries[ $key ] = $entry;
	}

	$natural = buddy_extras_tabs_union_order( $seen[ $scope . '_natural' ], array_keys( $items ) );
	$sorted  = array();
	foreach ( $natural as $key ) {
		if ( isset( $entries[ $key ] ) ) {
			$sorted[ $key ] = $entries[ $key ];
		}
	}
	$seen[ $scope ]              = $sorted;
	$seen[ $scope . '_natural' ] = array_keys( $sorted );

	if ( $seen !== $before ) {
		update_option( BUDDY_EXTRAS_TABS_SEEN_OPTION, $seen, false );
	}
}

/**
 * The recorded tabs: `profile` and `groups` (key => label, slug, and for
 * profiles subnavs: slug => label), in their natural order, and that order
 * as `profile_natural` and `groups_natural`.
 *
 * @since 1.2.0
 *
 * @return array{profile: array<string, array>, groups: array<string, array>, profile_natural: string[], groups_natural: string[]}
 */
function buddy_extras_tabs_get_seen() {
	$seen = get_option( BUDDY_EXTRAS_TABS_SEEN_OPTION, array() );
	$seen = is_array( $seen ) ? $seen : array();

	$out = array(
		'profile'         => array(),
		'groups'          => array(),
		'profile_natural' => array(),
		'groups_natural'  => array(),
	);
	foreach ( array( 'profile', 'groups' ) as $scope ) {
		foreach ( (array) ( $seen[ $scope ] ?? array() ) as $key => $entry ) {
			$key = buddy_extras_tabs_clean_key( $key );
			if ( '' === $key || ! is_array( $entry ) ) {
				continue;
			}
			$clean = array(
				'label' => isset( $entry['label'] ) && is_string( $entry['label'] ) ? $entry['label'] : $key,
				'slug'  => isset( $entry['slug'] ) && is_string( $entry['slug'] ) ? $entry['slug'] : $key,
			);
			if ( 'profile' === $scope ) {
				$clean['subnavs'] = array();
				foreach ( (array) ( $entry['subnavs'] ?? array() ) as $sub => $label ) {
					$sub = buddy_extras_tabs_clean_key( $sub );
					if ( '' !== $sub ) {
						$clean['subnavs'][ $sub ] = is_string( $label ) ? $label : $sub;
					}
				}
			}
			$out[ $scope ][ $key ] = $clean;
		}
		$out[ $scope . '_natural' ] = array_keys( $out[ $scope ] );
	}

	return $out;
}

/**
 * Re-adds the Toolbar's account menu items (and their sub-items) in the
 * order of the profile tabs, when "Toolbar" is on.
 *
 * @since 1.2.0
 */
function buddy_extras_tabs_apply_toolbar() {
	global $wp_admin_bar;

	if ( ! $wp_admin_bar instanceof WP_Admin_Bar || ! is_user_logged_in() ) {
		return;
	}

	$config = buddy_extras_tabs_get_config();
	if ( ! $config['toolbar'] || ( ! $config['profile']['order'] && ! $config['profile']['subnavs'] ) ) {
		return;
	}

	$nodes = $wp_admin_bar->get_nodes();
	if ( ! is_array( $nodes ) ) {
		return;
	}

	$parent   = 'my-account-buddypress';
	$children = array();
	foreach ( $nodes as $id => $node ) {
		if ( $parent === $node->parent ) {
			$children[ buddy_extras_tabs_toolbar_key( (string) $id ) ] = (string) $id;
		}
	}
	if ( ! $children ) {
		return;
	}

	// The whole order of the profile tabs as profiles show it (with the tabs
	// the stored order doesn't know in their places), so the menu matches
	// the profile even where the Toolbar's own order differs.
	$saved = buddy_extras_tabs_normalize_saved( $config['profile']['order'], buddy_extras_tabs_toolbar_slug_map() );
	$seen  = buddy_extras_tabs_get_seen();
	if ( $saved && $seen['profile_natural'] ) {
		$saved = buddy_extras_tabs_merge_order( buddy_extras_tabs_union_order( $seen['profile_natural'], $saved ), $saved );
	}
	$order = buddy_extras_tabs_merge_order( array_keys( $children ), $saved );
	foreach ( $order as $key ) {
		$id = $children[ $key ];
		buddy_extras_tabs_readd_toolbar_node( $id );

		$saved = $config['profile']['subnavs'][ $key ] ?? array();
		$subs  = array();
		foreach ( $nodes as $sub_id => $node ) {
			if ( $id === $node->parent ) {
				$sub_key          = 0 === strpos( (string) $sub_id, $id . '-' ) ? substr( (string) $sub_id, strlen( $id ) + 1 ) : (string) $sub_id;
				$subs[ $sub_key ] = (string) $sub_id;
			}
		}
		$sub_order = $saved ? buddy_extras_tabs_merge_order( array_keys( $subs ), $saved ) : array_keys( $subs );
		foreach ( $sub_order as $sub_key ) {
			buddy_extras_tabs_readd_toolbar_node( $subs[ $sub_key ] );
		}
	}
}

/**
 * The tab key of an account menu item: its id without `my-account-`
 * (BuddyPress names them after the component).
 *
 * @since 1.2.0
 *
 * @param string $id Node id.
 * @return string
 */
function buddy_extras_tabs_toolbar_key( $id ) {
	return 0 === strpos( $id, 'my-account-' ) ? substr( $id, 11 ) : $id;
}

/**
 * Slug => key of the logged-in member's profile tabs, for stored keys that
 * are slugs (`profile` for xprofile).
 *
 * @since 1.2.0
 * @access private
 *
 * @return array<string, string>
 */
function buddy_extras_tabs_toolbar_slug_map() {
	$map = array( 'profile' => 'xprofile' );
	$bp  = buddypress();
	if ( ! empty( $bp->members->nav ) ) {
		foreach ( buddy_extras_tabs_nav_items( $bp->members->nav->get_primary( array(), false ) ) as $item ) {
			$map[ (string) $item->slug ] = buddy_extras_tabs_profile_key( $item );
		}
	}

	return $map;
}

/**
 * Removes a Toolbar node and adds it again, so it comes after the nodes
 * added before it.
 *
 * @since 1.2.0
 * @access private
 *
 * @param string $id Node id.
 */
function buddy_extras_tabs_readd_toolbar_node( $id ) {
	global $wp_admin_bar;

	$node = $wp_admin_bar->get_node( $id );
	if ( ! $node ) {
		return;
	}
	$wp_admin_bar->remove_node( $id );
	$wp_admin_bar->add_node( (array) $node );
}

/**
 * The slug of a profile tab key (for the default tab): the Photos slug for
 * `photos`, `profile` for xprofile, a component's slug, else the key.
 *
 * @since 1.2.0
 *
 * @param string $key Tab key.
 * @return string
 */
function buddy_extras_tabs_profile_slug( $key ) {
	if ( 'photos' === $key && buddy_extras_is_module_active( 'photos' ) ) {
		return buddy_extras_photos_tab_slug();
	}
	if ( 'xprofile' === $key ) {
		return function_exists( 'bp_get_profile_slug' ) ? bp_get_profile_slug() : 'profile';
	}

	$bp = buddypress();
	if ( isset( $bp->{$key} ) && is_object( $bp->{$key} ) && ! empty( $bp->{$key}->slug ) ) {
		return (string) $bp->{$key}->slug;
	}

	$seen = buddy_extras_tabs_get_seen();

	return isset( $seen['profile'][ $key ]['slug'] ) ? (string) $seen['profile'][ $key ]['slug'] : $key;
}

/**
 * Notes whether the request is a member's profile root (no tab in the
 * address), before BuddyPress picks its default tab.
 *
 * @since 1.2.0
 */
function buddy_extras_tabs_before_canonical_stack() {
	buddy_extras_tabs_profile_root( bp_displayed_user_id() && '' === (string) bp_current_component() );
}

/**
 * Whether the request is a member's profile root, as noted by
 * buddy_extras_tabs_before_canonical_stack().
 *
 * @since 1.2.0
 * @access private
 *
 * @param bool|null $set Value to store; null to read it.
 * @return bool
 */
function buddy_extras_tabs_profile_root( $set = null ) {
	static $root = false;

	if ( null !== $set ) {
		$root = (bool) $set;
	}

	return $root;
}

/**
 * Opens a profile on the chosen default tab ("Default profile tab"), when
 * the address has no tab and wp-config.php doesn't set BP_DEFAULT_COMPONENT.
 *
 * Works for any tab (BuddyPress's own constant only takes its own
 * components).
 *
 * @since 1.2.0
 */
function buddy_extras_tabs_default_profile_tab() {
	static $root_checked = false;

	$config = buddy_extras_tabs_get_config();
	$key    = $config['profile']['default'];
	if ( '' === $key || ( defined( 'BP_DEFAULT_COMPONENT' ) && BP_DEFAULT_COMPONENT ) || $root_checked ) {
		return;
	}
	$root_checked = true;

	$slug = buddy_extras_tabs_profile_slug( $key );
	$bp   = buddypress();
	if ( '' === $slug || ! bp_displayed_user_id() ) {
		return;
	}

	$is_root = buddy_extras_tabs_profile_root();
	// The tab must belong to an active component (or be the Photos tab).
	$component = 'xprofile' === $key ? 'xprofile' : $key;
	if ( 'photos' !== $key && ! bp_is_active( $component ) && ! isset( $bp->loaded_components[ $slug ] ) ) {
		return;
	}

	// BuddyPress keeps these in its data store (magic __set), as it does itself.
	$bp->__set( 'default_component', $slug );
	if ( $is_root ) {
		$bp->__set( 'current_component', $slug );
		unset( $bp->canonical_stack['component'] );
	}
}

/**
 * The tab a group opens on ("Default group tab"), when one is chosen.
 *
 * @since 1.2.0
 *
 * @param string $extension BuddyPress's default (home, or BP_GROUPS_DEFAULT_EXTENSION).
 * @return string
 */
function buddy_extras_tabs_default_group_tab( $extension ) {
	if ( defined( 'BP_GROUPS_DEFAULT_EXTENSION' ) ) {
		return $extension;
	}

	$key = buddy_extras_tabs_get_config()['groups']['default'];
	if ( '' === $key ) {
		return $extension;
	}

	return 'photos' === $key ? buddy_extras_photos_tab_slug() : $key;
}

/**
 * Sends a visitor to the group's Home when the group has no tab for the
 * chosen default (a group without a forum, a tab the visitor may not see),
 * instead of a "page not found".
 *
 * @since 1.2.0
 */
function buddy_extras_tabs_missing_group_default() {
	if ( ! bp_is_active( 'groups' ) || ! bp_is_group() || bp_action_variables() ) {
		return;
	}

	$default = buddy_extras_tabs_default_group_tab( 'home' );
	if ( 'home' === $default || bp_current_action() !== $default ) {
		return;
	}

	$group_slug = (string) bp_get_current_group_slug();
	$items      = buddypress()->groups->nav->get_secondary(
		array(
			'parent_slug' => $group_slug,
			'slug'        => $default,
		),
		false
	);
	$item       = $items ? reset( $items ) : null;

	if ( ! $item || empty( $item->user_has_access ) ) {
		$group = groups_get_current_group();
		if ( $group ) {
			bp_core_redirect( bp_get_group_url( $group, bp_groups_get_path_chunks( array( 'home' ) ) ) );
		}
	}
}

/**
 * Leaves out the Nouveau template pack's own tab order (Customizer), so the
 * order chosen here applies.
 *
 * @since 1.2.0
 *
 * @param array $args Nouveau's appearance settings.
 * @return array
 */
function buddy_extras_tabs_unset_nouveau_order( $args ) {
	unset( $args['user_nav_order'], $args['group_nav_order'] );

	return $args;
}

/*
 * ---------------------------------------------------------------------------
 * The settings page
 * ---------------------------------------------------------------------------
 */

/**
 * Profile tabs that only their member sees: not offered as the default
 * profile tab (visitors would get a "page not found").
 *
 * @since 1.2.0
 *
 * @return string[] Keys.
 */
function buddy_extras_tabs_private_profile_keys() {
	/**
	 * Filters the profile tabs that can't be the default profile tab.
	 *
	 * @since 1.2.0
	 *
	 * @param string[] $keys Tab keys.
	 */
	return (array) apply_filters( 'buddy_extras_tabs_private_profile_keys', array( 'messages', 'notifications', 'settings' ) );
}

/**
 * Group tabs not every visitor has: not offered as the default group tab.
 *
 * @since 1.2.0
 *
 * @return string[] Keys.
 */
function buddy_extras_tabs_private_group_keys() {
	/**
	 * Filters the group tabs that can't be the default group tab.
	 *
	 * @since 1.2.0
	 *
	 * @param string[] $keys Tab keys.
	 */
	return (array) apply_filters( 'buddy_extras_tabs_private_group_keys', array( 'admin', 'send-invites', 'request-membership', 'invite-anyone', 'notifications' ) );
}

/**
 * The tabs for the settings page, in the order the site shows them: the
 * current member's profile tabs (built here, as on their profile), the
 * group tabs of BuddyPress and the known plugins, and every tab recorded
 * on the site (tabs other plugins add on group pages, or only for some
 * members). Visiting the settings page records the profile tabs it finds.
 *
 * @since 1.2.0
 *
 * @return array{profile: array<string, array{label: string, slug: string, subnavs: array<string, string>}>, groups: array<string, array{label: string, slug: string}>}
 */
function buddy_extras_tabs_admin_lists() {
	$bp     = buddypress();
	$config = buddy_extras_tabs_get_config();

	// The profile nav is only built on BuddyPress pages; build the current
	// member's as their own profile would.
	if ( ! did_action( 'bp_setup_nav' ) && is_user_logged_in() && isset( $bp->displayed_user ) ) {
		$displayed              = isset( $bp->displayed_user->id ) ? (int) $bp->displayed_user->id : 0;
		$bp->displayed_user->id = get_current_user_id();
		do_action( 'bp_setup_nav' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- BuddyPress's own action.
		$bp->displayed_user->id = $displayed;
	}

	$items   = array();
	$subnavs = array();
	if ( ! empty( $bp->members->nav ) ) {
		foreach ( buddy_extras_tabs_natural_sort( buddy_extras_tabs_nav_items( $bp->members->nav->get_primary() ), 'profile' ) as $item ) {
			$key             = buddy_extras_tabs_profile_key( $item );
			$items[ $key ]   = $item;
			$subnavs[ $key ] = array();
			foreach ( buddy_extras_tabs_natural_sort( buddy_extras_tabs_nav_items( $bp->members->nav->get_secondary( array( 'parent_slug' => $item->slug ) ) ), 'profile/' . $item->slug ) as $sub ) {
				$subnavs[ $key ][ buddy_extras_tabs_clean_key( $sub->slug ) ] = $sub;
			}
		}
	}
	if ( $items ) {
		buddy_extras_tabs_record_seen( 'profile', $items, $subnavs );
	}
	$seen = buddy_extras_tabs_get_seen();

	// Profile: what was recorded (now including this member's tabs).
	$profile = array();
	foreach ( $seen['profile'] as $key => $entry ) {
		$sub_order = buddy_extras_tabs_merge_order( array_keys( $entry['subnavs'] ), $config['profile']['subnavs'][ $key ] ?? array() );
		$subs      = array();
		foreach ( $sub_order as $sub ) {
			$subs[ $sub ] = $entry['subnavs'][ $sub ];
		}
		$profile[ $key ] = array(
			'label'   => $entry['label'],
			'slug'    => $entry['slug'],
			'subnavs' => $subs,
		);
	}
	$profile = buddy_extras_tabs_order_entries( $profile, $config['profile']['order'] );

	// Groups: BuddyPress's group screens, the known plugins' tabs, and what was recorded.
	$groups = array();
	if ( bp_is_active( 'groups' ) ) {
		$known = array();
		foreach ( (array) bp_get_group_screens( 'read' ) as $slug => $screen ) {
			// bbPress adds a stray `name` entry next to its forum screen.
			if ( ! is_array( $screen ) ) {
				continue;
			}
			$known[ (string) $slug ] = array(
				'label'    => buddy_extras_tabs_label( str_replace( '%s', '', (string) ( $screen['name'] ?? $slug ) ) ),
				'position' => (int) ( $screen['position'] ?? 99 ),
			);
		}
		$known['admin'] = array(
			'label'    => _x( 'Manage', 'Group tab', 'buddy-extras' ),
			'position' => 1000,
		);
		if ( function_exists( 'bbp_is_group_forums_active' ) && bbp_is_group_forums_active() ) {
			$known['forum'] = array(
				'label'    => _x( 'Forum', 'Group tab', 'buddy-extras' ),
				'position' => 15,
			);
		}
		// Of the plugin that runs Photos. Whether groups have it there is known
		// on a group's page only, so here as it was set in this plugin.
		if ( buddy_extras_is_module_active( 'photos' ) && ! empty( buddy_extras_photos_stored_settings()['photos_groups'] ?? true ) ) {
			$known['photos'] = array(
				'label'    => _x( 'Photos', 'Group tab', 'buddy-extras' ),
				'position' => 80,
			);
		}
		uasort(
			$known,
			function ( $a, $b ) {
				return $a['position'] - $b['position'];
			}
		);

		foreach ( buddy_extras_tabs_union_order( array_keys( $known ), $seen['groups_natural'] ) as $key ) {
			$key = buddy_extras_tabs_clean_key( $key );
			if ( '' === $key ) {
				continue;
			}
			$groups[ $key ] = array(
				'label' => $seen['groups'][ $key ]['label'] ?? ( $known[ $key ]['label'] ?? $key ),
				'slug'  => $seen['groups'][ $key ]['slug'] ?? $key,
			);
		}
		$groups = buddy_extras_tabs_order_entries( $groups, $config['groups']['order'] );
	}

	return array(
		'profile' => $profile,
		'groups'  => $groups,
	);
}

/**
 * Puts entries (key => data, in natural order) in the stored order.
 *
 * @since 1.2.0
 * @access private
 *
 * @param array<string, array> $entries Entries.
 * @param string[]             $saved   Stored order.
 * @return array<string, array>
 */
function buddy_extras_tabs_order_entries( $entries, $saved ) {
	$slug_to_key = array();
	foreach ( $entries as $key => $entry ) {
		$slug_to_key[ $entry['slug'] ] = $key;
	}

	$out = array();
	foreach ( buddy_extras_tabs_merge_order( array_keys( $entries ), buddy_extras_tabs_normalize_saved( $saved, $slug_to_key ) ) as $key ) {
		$out[ $key ] = $entries[ $key ];
	}

	return $out;
}
