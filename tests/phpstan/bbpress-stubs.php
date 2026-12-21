<?php
/**
 * Declarations of the bbPress functions the plugin calls, for PHPStan only
 * (listed in phpstan.neon.dist under scanFiles; never loaded). bbPress is
 * optional and CI does not download it. The plugin checks with
 * function_exists() before calling them.
 * Signatures follow bbPress 2.6.
 *
 * @package Buddy_Extras
 */

// phpcs:disable -- Declarations only.

/** @return string */
function bbp_get_forum_post_type() {}
/** @return string */
function bbp_get_topic_post_type() {}
/** @return string */
function bbp_get_reply_post_type() {}
/** @return string */
function bbp_get_hidden_status_id() {}
/**
 * @param array<string, mixed> $args forum_id, user_id, check_ancestors.
 * @return bool
 */
function bbp_user_can_view_forum( $args = array() ) {}
/**
 * @param int $topic_id Topic id.
 * @return int
 */
function bbp_get_topic_id( $topic_id = 0 ) {}
/**
 * @param int $reply_id Reply id.
 * @return int
 */
function bbp_get_reply_id( $reply_id = 0 ) {}
/** @return bool */
function bbp_has_errors() {}
/**
 * @param int    $reply_id     Reply id.
 * @param string $redirect_to  Redirect to.
 * @return string
 */
function bbp_get_reply_url( $reply_id = 0, $redirect_to = '' ) {}
/**
 * @param int    $topic_id    Topic id.
 * @param string $redirect_to Redirect to.
 * @return string
 */
function bbp_get_topic_permalink( $topic_id = 0, $redirect_to = '' ) {}
/**
 * @param int $topic_id Topic id.
 * @return int
 */
function bbp_get_topic_forum_id( $topic_id = 0 ) {}
/**
 * @return string
 */
function bbp_get_keymaster_role() {}
/**
 * @param int    $user_id  User id.
 * @param string $new_role Forum role.
 * @return string|false
 */
function bbp_set_user_role( $user_id = 0, $new_role = '' ) {}
/**
 * @param array<string, mixed> $forum_data Post data.
 * @param array<string, mixed> $forum_meta Meta.
 * @return int
 */
function bbp_insert_forum( $forum_data = array(), $forum_meta = array() ) {}
/**
 * @param array<string, mixed> $topic_data Post data.
 * @param array<string, mixed> $topic_meta Meta.
 * @return int
 */
function bbp_insert_topic( $topic_data = array(), $topic_meta = array() ) {}
/**
 * @param array<string, mixed> $reply_data Post data.
 * @param array<string, mixed> $reply_meta Meta.
 * @return int
 */
function bbp_insert_reply( $reply_data = array(), $reply_meta = array() ) {}
/**
 * @param int $reply_id Reply id.
 * @return int
 */
function bbp_get_reply_forum_id( $reply_id = 0 ) {}
/**
 * @param int $topic_id Topic id.
 * @return mixed
 */
function bbp_spam_topic( $topic_id = 0 ) {}
/**
 * @param int $reply_id Reply id.
 * @return mixed
 */
function bbp_spam_reply( $reply_id = 0 ) {}
/**
 * @return int
 */
function bbp_get_current_user_id() {}
/**
 * @param string $code    Error code.
 * @param string $message Message.
 * @param mixed  $data    Data.
 * @return void
 */
function bbp_add_error( $code = '', $message = '', $data = '' ) {}
/**
 * @return object
 */
function bbpress() {}
/** @return bool */
function bbp_is_single_topic() {}
/** @return bool */
function bbp_is_single_reply() {}
/** @return bool */
function bbp_is_single_user() {}
/** @return int */
function bbp_get_displayed_user_id() {}
/**
 * @param int $reply_id Reply id.
 * @return int
 */
function bbp_get_reply_topic_id( $reply_id = 0 ) {}
/**
 * @param int $forum_id Forum id.
 * @return int[]
 */
function bbp_get_stickies( $forum_id = 0 ) {}
/** @return int[] */
function bbp_get_super_stickies() {}
/**
 * @param int  $topic_id Topic id.
 * @param bool $super    Whether it is sticky in every forum.
 * @return bool
 */
function bbp_stick_topic( $topic_id = 0, $super = false ) {}
/**
 * @param int $topic_id Topic id.
 * @return bool
 */
function bbp_unstick_topic( $topic_id = 0 ) {}
/**
 * @param WP_Query|null $query Query.
 * @return void
 */
function bbp_set_404( $query = null ) {}
/**
 * @param array<string, mixed> $args Query arguments.
 * @return bool
 */
function bbp_has_topics( $args = array() ) {}
/**
 * @param array<string, mixed> $args Query arguments.
 * @return bool
 */
function bbp_has_replies( $args = array() ) {}
/**
 * @param array<string, mixed> $args Query arguments.
 * @return bool
 */
function bbp_has_search_results( $args = array() ) {}
/**
 * @param int $user_id   User id.
 * @param int $object_id Forum or topic id.
 * @return bool
 */
function bbp_add_user_subscription( $user_id = 0, $object_id = 0 ) {}
/**
 * @param int                  $reply_id       Reply id.
 * @param int                  $topic_id       Topic id.
 * @param int                  $forum_id       Forum id.
 * @param array<string, mixed> $anonymous_data Anonymous author.
 * @param int                  $reply_author   Author.
 * @return bool
 */
function bbp_notify_topic_subscribers( $reply_id = 0, $topic_id = 0, $forum_id = 0, $anonymous_data = array(), $reply_author = 0 ) {}
/**
 * @param int                  $topic_id       Topic id.
 * @param int                  $forum_id       Forum id.
 * @param array<string, mixed> $anonymous_data Anonymous author.
 * @param int                  $topic_author   Author.
 * @return bool
 */
function bbp_notify_forum_subscribers( $topic_id = 0, $forum_id = 0, $anonymous_data = array(), $topic_author = 0 ) {}
/** @return string */
function bbp_get_component_name() {}
/**
 * @param int                  $reply_id       Reply id.
 * @param int                  $topic_id       Topic id.
 * @param int                  $forum_id       Forum id.
 * @param array<string, mixed> $anonymous_data Anonymous author.
 * @param int                  $author_id      Author.
 * @param bool                 $is_edit        Whether it is an edit.
 * @param int                  $reply_to       Reply it answers.
 * @return void
 */
function bbp_buddypress_add_notification( $reply_id = 0, $topic_id = 0, $forum_id = 0, $anonymous_data = array(), $author_id = 0, $is_edit = false, $reply_to = 0 ) {}

/**
 * @param bool                 $success Whether it worked.
 * @param string               $content What to show.
 * @param int                  $status  HTTP status.
 * @param array<string, mixed> $extras  More fields.
 * @return never
 */
function bbp_ajax_response( $success = false, $content = '', $status = -1, $extras = array() ) {}
