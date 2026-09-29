# Advanced Custom Fields support

Which kinds of ACF field the Store Manager portal can edit, how it stores
each one, and which kinds it leaves alone. Written against version 1.3.0-rc.3 of
the plugin and read from `integrations/Acf/AcfFieldProvider.php`. If this
page and that file disagree, the file is right and this page is out of date.

## Before anything else: approval

No ACF field appears in the portal until an administrator ticks it on
**WooCommerce → Store Manager → Extra fields**. The list there is every field in
every group that could apply to a product or a variation. It shows, for each
field, whether the portal can edit it and why not if it cannot.

Approving a field can relabel it, move it to another section, change its
order or make it read-only. Approving cannot change its kind, where it is
stored, or turn an unsupported kind into a supported one. A site upgrading
from 1.1 sees no ACF fields in the portal until they are approved. That is
deliberate: 1.1 showed every supported field automatically, including ones
other plugins added later.

## What "supported" means

A supported field is shown with a control that can hold everything ACF stores
for it. It is written back through ACF (`update_field()` by field key, so ACF's
own reference stays in step), in exactly the form ACF stores. The value is
read back after writing, so a save is only reported as done when the value is
really there.

A field is only ever written when it was changed. Opening a product and saving
something else leaves every ACF value exactly as it was, byte for byte.

## Supported kinds

| ACF kind | In the portal | Stored as | ACF settings honoured |
| --- | --- | --- | --- |
| Text | Text box | Text, tags removed | Required, placeholder, instructions, default, character limit (and never more than 2,000 characters) |
| Text Area | Text area | Text, with the markup ACF allows kept (`wp_kses_post`) | Required, placeholder, instructions, character limit (and never more than 10,000 characters) |
| Number | Number box | The number, in plain form (3.50 is stored as 3.5) | Required, min, max |
| Range | Number box | As Number | Required, min, max |
| Email | Email box | The address | Required |
| Url | Address box | The address | Required |
| oEmbed | Address box | The address, as ACF stores it | Required |
| Wysiwyg Editor | The portal's formatting editor, or a plain box for content it cannot hold unchanged | Markup, through `wp_kses_post` | Required, instructions |
| Select | Drop-down | The chosen value | Required, choices, "select multiple values" (becomes a checklist) |
| Checkbox | Checklist | A list of chosen values | Required, choices |
| Radio Button | Drop-down | The chosen value | Required, choices |
| Button Group | Drop-down | The chosen value | Required, choices |
| True / False | Switch | 1 or 0 | Required, which for ACF means it must be switched on |
| Date Picker | Date box | `Ymd`, as ACF stores it (20260923) | Required |
| Date Time Picker | Date and time box | `Y-m-d H:i:s`, as ACF stores it | Required |
| Time Picker | Time box when the stored value is a time, a text box otherwise | `H:i:s` | Required; the value is checked as a time |
| Color Picker | Text box with a colour chooser beside it | `#rrggbb`, or `rgba()` when opacity is on | Required, enable opacity; the value is checked as a colour |
| Image | Photo chooser and upload | The image's id | Required |
| Gallery | Photo grid with move earlier/later and remove | A list of image ids | Required, minimum and maximum number of images (up to 100 in the portal) |
| File | File chooser and upload, showing name, type and size | The file's id | Required, allowed file types, maximum size |

Notes on the table:

- **Choices that are no longer offered.** A value stored before its choice was
  removed from the field, or entered through ACF's "allow custom values", is
  shown as "value (no longer offered)" so it can be seen and taken off. The
  server still only accepts listed choices for anything new.
- **One value where a list is expected.** A checkbox field holding a single
  stored value, for example one that was a radio field before, is read as a
  list of that one value, the way ACF reads it, so nothing is lost on the next
  save.
- **Dates.** ACF stores a date picker's value as `Ymd` whatever its display
  format. The portal converts it for the date box and back again. A value that
  is already `Y-m-d`, as version 1.1 stored dates it edited, is shown
  correctly, and stored as ACF expects the next time that date is changed.
  Fields are only written when they change, so it stays as it is until then.
- **Photos.** Removing a photo from an image field clears the field. A photo in
  a gallery that is no longer in the media library is shown as missing rather
  than silently dropped; the gallery cannot be saved until it is removed.
- **Files.** Uploads go through WordPress's own media handling. A file field
  accepts the file types the site allows, narrowed to the field's own list
  when it has one. It never accepts web pages, scripts, SVG, XML or
  programs, even for an administrator.
- **Read-only and disabled.** An ACF field marked read-only or disabled is
  shown and never written.

## Kinds that are not offered

These are listed on the settings screen with the reason, never shown in the
portal, and never written. Their stored values are left exactly as they are,
and they stay editable in the WordPress admin.

| ACF kind | Why |
| --- | --- |
| Password | Holds a password or another secret. The portal never shows fields like this to anybody, and never sends them to the browser. |
| Repeater, Flexible Content, Group, Clone | Hold several values arranged together, which a single control cannot show without risking what is stored. |
| Link, Google Map | Hold several values together (an address and its label; a place and its coordinates). |
| Relationship, Post Object, Page Link, Taxonomy, User | Point at other content on the site. |
| Anything else | A kind the portal does not know, such as one another plugin adds, is listed by name with a note that it is left untouched. |

Tabs, messages and accordions arrange ACF's own form and hold no value, so they
are skipped without being listed. Fields that a "seamless" clone brings into a
group are not offered either, even when the underlying kind is supported. ACF
hands them over as if they were the group's own, but where their values are
stored depends on the clone's settings, and a value saved where the theme never
reads it is worse than one left to the WordPress admin.

## Conditional logic

ACF can show a field only when others hold certain values. The portal follows
those rules where it can, and says on the approval screen whether it does:

- **Followed.** Every rule uses an operator the portal understands (`==`,
  `!=`, `==empty`, `!=empty`, `==contains`, `!=contains`, `==pattern`, `<`,
  `>`), and every field it refers to is shown in the portal or can be
  decided from what is stored. The field appears and disappears as the
  others change, as it does in ACF.
- **Always shown.** A rule the portal cannot follow (an unknown operator, a
  pattern that does not compile, a field that does not exist) leaves the
  field always visible. Showing a field too often is safe; hiding one that
  should be filled in is not.
- A rule about a field that is **not** approved for the portal is decided on
  the server from the stored value, or the field's default when nothing is
  stored, as ACF reads it. Only the outcome, shown or hidden, is
  sent, never the other field's value.
- A field hidden by its conditions is neither required nor written. Its
  stored value is kept, as ACF keeps it.

## Which groups are considered

A field group is listed when any of its location rules could place it on a
product or a variation with `==`:

- post type is product or product variation;
- product category, product tag or a product attribute;
- one particular product or variation;
- any rule whose parameter starts with `product` or `woo`, which is how
  WooCommerce extensions describe their own locations.

A group shown on "everything except products" is not a product group.

From 1.3.0-rc.3 the page also says, under each group's title, where ACF shows
the group, in ACF's own words ("Post Type is Product and Post Taxonomy is
Category “Clothing”"), so a field is looked for on the products it applies to.

Which fields a given product is offered is still decided by ACF itself, from
the product's own details. An approved field never appears on a product where
ACF would not show it.

One ACF rule is answered for the portal rather than by ACF: **Current User is
Viewing back end** (or front end). ACF decides it by whether the page is inside
wp-admin, and the portal is not. The portal is where the store is run from, so
from 1.3.0-rc.2 it counts as the back end: a group limited to the back end is
shown there as it is in wp-admin, and one limited to the front end is not.

## When an approved field does not appear

The Extra fields page runs inside wp-admin and the portal does not. From
1.3.0-rc.2 the page says so beside a field in each of these cases, which used
to be approvable and then never appear:

- **Registered only inside wp-admin.** Some themes and plugins register their
  field groups only for the admin. The portal cannot load such a group, so
  the page flags each approved field of it once the portal has looked for it
  (after someone opens a product in the portal). The fix is the site's: the
  group has to be registered for every request, on ACF's `acf/init` hook.
- **A name the portal refuses.** A name starting with an underscore, or one
  WordPress keeps for its own records, is left alone. Such a field is listed
  as not available, with the reason, and cannot be approved. Renaming it in
  ACF makes it available.
- **Two fields with one name.** The portal knows a field by its name, and ACF
  stores it under that name, so of two approved fields with the same name on
  products (or on variations) only the first appears. The page names the
  field each shares its name with.
- **A group that can never appear in the portal** (from 1.3.0-rc.3). Some
  rules depend not on the product but on where it is being edited, and never
  hold in the portal: "Current User is Viewing front end", or "Post Template
  is Default Template", since products have no templates. When every rule set
  of a group holds such a rule, the page says the group never appears in the
  portal and names the rule to change in ACF. Only rules ACF itself can decide
  without a product are judged this way, and only when ACF's own matcher
  agrees; a rule about the product, such as its category, is never counted
  against a group. The fields can still be switched on.

### Checking one product

From 1.3.0-rc.3, **WooCommerce → Store Manager → Diagnostics → Check a
product’s fields** answers "why is this field not on this product?" without
WP-CLI. Enter a product or variation number. For each ACF field meant for it,
the check shows its group, name and kind, whether it is switched on, whether
anything is stored in it (never what), and whether the portal shows it. For a
field it does not show, it gives the first reason, in this order:

1. its kind is not one the portal edits (a repeater, a password…);
2. its name is one the portal leaves alone;
3. its group does not apply to this product, and the rule that does not hold;
4. it is not switched on, or is switched off, on the Extra fields page;
5. another switched-on field with the same name is shown instead;
6. its ACF conditions hide it on this product;
7. something else on the site, such as another plugin or the theme, removes it.

It also lists fields that are switched on but that ACF does not load outside
wp-admin, and points out groups that depend on the signed-in person's role,
because the check answers for the administrator asking. A variation's fields
are checked on the variation itself.

The check is a REST request (`GET /diagnostics/fields/{id}`), so it runs
outside wp-admin exactly as the portal does, and it uses the same code the
portal uses to decide what to send. It is for administrators only (the same
right as the settings screen, plus the right to edit that product), and it
changes nothing.

`bin/diagnose-fields.php` in the plugin's repository does the same from
WP-CLI, for a developer or for a site where the Diagnostics tab cannot be
reached: `wp eval-file diagnose-fields.php <product-id> --user=<login>`. It
changes nothing and never prints what a field holds.

## Fields added by hand

WooCommerce → Store Manager → Extra fields also lets an administrator add
fields that are not ACF's, by name. A name that an ACF group applying to a
product uses is left to ACF on that product, whether or not ACF has saved a
value there yet: the hand-added field is not offered there, and cannot write
over what ACF keeps.
