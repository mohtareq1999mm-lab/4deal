# Glossary

Shared language for 4Deal. Terms only; no implementation detail.

**User**
A public account. Its status is pending, active or suspended.

**Admin**
A dashboard account. Its status is active or deactivated. An Admin is never called a "user".

**Super Admin**
A role held by an Admin, not a separate type of account.

**Role**
A named set of permissions. An Admin can hold several roles; their permissions are the sum.

**Permission**
The right to do one action, named `resource.action` (for example `users.suspend`).

**Pending account**
A User who registered but has not yet entered the verification code. It expires after 48 hours.

**Suspend**
Stop a User from using the platform. Applies to Users only.

**Deactivate**
Stop an Admin from using the dashboard. Applies to Admins only.

**Verification code**
A 6-digit one-time code sent by email, for one purpose only.

**Backup code**
A one-time emergency sign-in code for an Admin when the email code does not arrive.

**Release (a mobile number)**
An Admin action that removes a mobile number from a User's account. The Admin never types a number.

**Number missing**
The state of a User who has no mobile number, after a release or after a Google sign-up.

**Cairo day**
A calendar day in the Africa/Cairo time zone. Every expiry ends at 23:59:59 on its Cairo day.

**Monthly cycle**
A calendar month counted from the day the account was activated. When that day does not exist in a month, the last day of the month is used.

**Legal document**
The Terms of Use or the Privacy Policy. Each has locked, published versions.

**Acceptance**
The record that a User accepted a version of a legal document, with the time and the language shown.

**Audit entry**
An unchangeable record of a sensitive action: who, what, target, time, old and new values, reason, IP and device.

**Request id**
A unique id made by the server for every request, returned to the caller and used to trace it.

**Setting**
A platform value an Admin can change inside defined limits, with a default that works when nothing is saved.

**Kill switch**
A setting that turns a feature on or off (Google sign-in, new registrations).

**Session**
One signed-in device of a User or Admin. It ends on sign-out, on password change, or when the account is suspended or deactivated.

**Access token**
A short-lived proof of sign-in (15 minutes) sent with each request.

**Refresh token**
A longer-lived secret, kept in a cookie, that gets a new access token. Each is used once; using an old one ends the whole Session family.

**Invitation**
An Admin account created by another Admin. The invitee sets a password with a one-time code and must change it at first sign-in.

**Arabic first**
Arabic is the required language of every legal text and of default replies. English is optional and falls back to Arabic.

**Failed-job alert**
An email to the operations contact when a background job fails for good.

**Category**
A node in the category tree that the Admin builds. The tree has as many levels as the Admin needs.

**Main category**
A category with no parent.

**Subcategory**
A category that has a parent, at any level.

**Leaf category**
A category with no children. Ads can be placed only in a leaf category that has a parent, so a main category never holds ads. A category that holds ads cannot get children until its ads are moved to other leaf categories.

**Field type**
A kind of input: short text, long text, number, single choice, multiple choice, yes or no, date, images or video. A field type has no label and belongs to no category.

**Category field**
A field type attached to one category, with its own label, placeholder, required and filterable flags, and position. Its type never changes after it is created.

**Option**
One choice of a single-choice or multiple-choice category field. It belongs to that field only.

**Inherited field**
A category field that a subcategory receives from its ancestors. It is shown before the subcategory's own fields and cannot be removed there.

**Hidden**
The state of a category, category field, option or location that is kept but no longer offered for new input. Saved values stay. Ads that already exist in a hidden category keep working as before until they expire. Hiding a category also hides everything under it. Not the same as Suspend or Deactivate.

**Move (a category)**
Give a category a new parent, or make it a main category. Everything under it moves with it, and the ads stay in their categories.

**Remove (a category or location)**
Delete it for good. Allowed only when nothing uses it.

**Fixed ad attribute**
The title, description and price of an ad. They are not category fields.

**Gallery**
The ordered images of one ad. It belongs to the ad, not to a category field. The first image is the cover on ad cards. Its label and limits come from the main category.

**Location**
A node in the location tree: a governorate or an area.

**Governorate**
A top-level location.

**Area**
A location inside a governorate. A User's account and each ad point to an area.
