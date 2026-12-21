// The relations layer (includes/core/relations/): the likes mirror seen from
// the browser. A member likes and unlikes a post with a comment and a post
// without comments through the Like (Favorite) buttons of whatever is active:
// the plugin's fallbacks with a default theme in either template pack, or
// Buddy Classic's own buttons. After each click the like row is there or gone
// (asked over the bridge), and the page reads as before: "You like this.",
// BuddyPress's favorite count, the buttons.

import { test, expect } from '../lib/fixtures.js';
import { createMembers, deleteUsers, php, setExtrasModules, uniq } from '../lib/wp.js';
import { postUpdate } from '../lib/data.js';
import { restoreState } from '../lib/state.js';

let A;
let B;
let withComment;
let withoutComment;
const tag = uniq('rel');

/** The member's like row on an item: '' when there is one, null when not. */
const likeRow = (user, id, objectType = 'activity') => php(
	'wp_cache_flush(); return buddy_extras_content_relation_get( (int) $args[0], $args[2], (int) $args[1], "like" );',
	[user, id, objectType]
);

/** BuddyPress's own record of the like. */
const favorite = (user, id) => php(
	'return array( in_array( (int) $args[1], array_map( "intval", (array) bp_activity_get_user_favorites( (int) $args[0] ) ), true ), (int) bp_activity_get_meta( (int) $args[1], "favorite_count" ) );',
	[user, id]
);

test.beforeAll(() => {
	[A, B] = createMembers(2, 'e2erel');
	setExtrasModules({ wall: true });
	withComment = postUpdate(B.id, 'Relations post with a comment ' + tag);
	php('return (int) bp_activity_new_comment( array( "activity_id" => (int) $args[0], "parent_id" => (int) $args[0], "content" => $args[1], "user_id" => (int) $args[2] ) );', [withComment, 'Relations comment ' + tag, B.id]);
	withoutComment = postUpdate(B.id, 'Relations post without comments ' + tag);
	expect(php('return buddy_extras_relations_ready();'), 'the relation tables exist').toBe(true);
});

test.afterAll(() => {
	restoreState();
	deleteUsers([A && A.id, B && B.id]);
});

for (const which of ['without comments', 'with a comment']) {
	test(`like and unlike a post ${which}: the mirror follows, the page reads as before`, async ({ as }) => {
		const id = which === 'with a comment' ? withComment : withoutComment;
		const page = await as(A);
		await page.goto(B.url + '/');
		const item = page.locator('#activity-' + id);
		await expect(item).toBeVisible();
		expect(likeRow(A.id, id), 'no like row before').toBeNull();

		await item.locator('a.fav').first().click();
		await expect(item.locator('a.unfav')).toHaveCount(1);
		expect(favorite(A.id, id), 'BuddyPress records the favorite').toEqual([true, 1]);
		await expect.poll(() => likeRow(A.id, id), 'the like row is there').toBe('');

		await page.reload();
		const again = page.locator('#activity-' + id);
		await expect(again.locator('a.unfav')).toHaveCount(1);
		await expect(again.locator('.activity-like-count').first()).toHaveText('You like this.');

		await again.locator('a.unfav').first().click();
		await expect(again.locator('a.fav')).toHaveCount(1);
		expect(favorite(A.id, id), 'BuddyPress removes the favorite').toEqual([false, 0]);
		await expect.poll(() => likeRow(A.id, id), 'the like row is gone').toBeNull();

		await page.reload();
		const after = page.locator('#activity-' + id);
		await expect(after.locator('a.fav')).toHaveCount(1);
		await expect(after.locator('.activity-like-count')).toHaveCount(0);
		expect(php('return buddy_extras_relations_likes_in_sync( array( (int) $args ) );', A.id), 'favorites and likes in sync').toBe(true);
	});
}
