# Activity Announcements (`includes/activity-types/`, roadmap ACT-06)

Developer notes. Module id `activity_types`, label "Activity
Announcements", off by default, experimental, since 1.5.0, requires
BuddyPress's activity component.

## Files

| File | What |
| --- | --- |
| `includes/activity-types/module.php` | Registration (tab `activity-types` order 60, option) and the frame of its settings page. |
| `includes/activity-types/activity-types-functions.php` | Loaded whenever BuddyPress is: the registered and protected types, the stored choice, saving, and the filters (hooked by `communitykit_activity_types_setup()` only while active). |
| `includes/activity-types/activity-types-admin.php` | wp-admin only: the table and its admin-post handler. |
| `tests/integration/features/test-activity-types.php` | 35 checks. |
| `tests/e2e/specs/feature-activity-types.spec.js` | The friendship flow, a crafted request, module off. |

## Data

Option `communitykit_activity_types_off` (autoloaded; it is read on every
activity query while the module is on): the sorted list of switched-off
type names. Declared in the registration's `options`. It is a list, which
the scalar settings of `communitykit_settings` cannot hold, so it has its own
admin-post handler (`communitykit_activity_types_save`, nonce of the same
name, `manage_options`), as Reactions' types do. No table, no personal data.

## Rules

- The table is built at render time from `bp_activity_get_actions()`, so
  types bbPress and other plugins register late are listed; one row per
  type (groups register `activity_update` too), naming every component that
  registered it.
- Protected, never switched off: `activity_update` (photo posts are updates)
  and `activity_comment`, plus the filter `communitykit_activity_types_protected`
  (string[]): a module whose posts carry member content (shares, polls) adds
  its type there. `communitykit_activity_types_off()` drops protected types
  from whatever is stored, and saving never stores them, so neither a crafted
  request nor a hand-written option switches them off.
- Saving: every registered non-protected type not posted is off. Types that
  are off but not registered now (their plugin is inactive) stay off.
- **Not recorded:** `bp_activity_before_save` (priority 1) empties the type
  of a **new** entry (no id yet) of a switched-off type, so
  `BP_Activity_Activity::save()` returns false (or its `WP_Error` when the
  caller asked for one), as for any entry it cannot record. Every component,
  bbPress and other plugins save through it, so one hook covers every type
  without a per-component filter. Updates of existing entries go through.
  Action `communitykit_activity_type_not_recorded` ( `$type`, `$activity` ).
- **Hidden, not deleted:** while a type is off, `bp_activity_get_where_conditions`
  adds `a.type NOT IN (…)` to every activity query that does not ask for
  entries by id (`in`/`include`: a single entry's page still opens what a
  link points to), and `communitykit_wall_ids_where` adds the same to the
  Wall's id pre-queries (Legacy profiles with the Wall load their entries by
  id afterwards). `bp_get_activity_show_filters_options` drops "Show:"
  options whose types are all off (`friendship_accepted,friendship_created`
  goes only when both are off). Switching a type on again shows its entries.
- **Why hide** rather than leave the old entries: the cost is one `NOT IN`
  on the indexed `type` column, only while a type is off; leaving them
  would keep stale announcements in streams the site owner just said they
  do not want, and the "Show:" filter would offer a kind no longer made.
- Module off: nothing hooked; every type is recorded and shown; the stored
  choice is kept.

## Later

Grouping several events of a type made in a short time into one entry
("5 new members joined") is not built; a possible later roadmap row.
