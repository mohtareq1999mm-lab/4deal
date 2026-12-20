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
A calendar month counted from a starting date, such as the date a slot's ad was last published. When that day does not exist in a month, the last day of the month is used. There is no account-wide cycle.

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
The state of a category, category field, option or location that is kept but no longer offered for new input. Saved values stay. Ads in a hidden category or area are not shown to visitors, but their owners still see them and their time keeps running. Hiding a category also hides everything under it. Not the same as Suspend or Deactivate.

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

**Ad**
One offer posted by a User in a leaf category. It is always in exactly one state: pending, live, paused, rejected, expired or suspended. A deleted ad is gone for visitors and the owner.

**Pending**
An ad waiting for its first review by the Admin. Visitors never see it.

**Live**
An approved ad that visitors can see.

**Paused**
A live ad that its owner has hidden from visitors. Its time keeps running.

**Rejected**
An ad the Admin refused at its first review, with a reason the owner sees. It has never been published.

**Expired**
An ad whose time has run out. A free ad keeps its slot and comes back only when the owner renews it. A paid ad expires when its subscription ends and comes back only through a new subscription during its grace period.

**Publication**
The moment an ad goes live through its first approval or a renewal. An edit, a replacement, a move or a reinstatement is not a publication.

**Slot**
One place in a User's free allowance. An ad holds its slot from submission. It gives the slot back only when it is rejected or deleted before ever being approved. A published ad keeps its slot, even when expired.

**Free allowance**
The fixed number of slots every User has for free ads. It is not a number of new ads per month.

**Renew**
The owner's action that publishes an expired ad again. It is possible one month after the ad's last publication, and only while the Admin has renewal turned on.

**Revision**
A change the owner proposes to an ad that has already been reviewed. The Admin must approve it before visitors see it. An ad has at most one open revision. A revision never changes the ad's category.

**Replace**
The owner's action that puts a completely new ad, possibly in another category, into the slot of an existing ad. The new ad starts with no reviews, views or contact counts. It keeps the old ad's publication date and end date, and the old ad is deleted when the new one is approved.

**Suspension**
The Admin's action that removes a harmful ad from visitors, with a reason. With "correction allowed" the owner may send up to three corrections. A "final" suspension allows none. Not the same as Suspend (a User).

**Reinstate**
The Admin's action that ends a suspension. The ad returns to its previous state, or becomes expired if its time ran out meanwhile.

**Move (an ad)**
The Admin's action that puts an ad into another leaf category. Values of fields the new category does not have are kept but not shown. Not the same as Move (a category).

**Contact details**
The phone and WhatsApp numbers set on one ad, each shown or hidden by the owner. Only signed-in Users can see them.

**Upload**
A file the owner sends straight to storage before saving the ad. An upload never attached to an ad is deleted after 24 hours.

**Package**
A paid offer the Admin sells: a number of ads, a period, and rights (where its ads may appear and which restricted categories they may enter). The free allowance is not a package.

**Subscription**
One User's copy of a package, from a purchase or an Admin gift. A purchase is created when a payment request is approved. It is approved (not started), active or ended. Later changes to the package do not change it. A User may hold several at once.

**Gift**
A subscription the Admin gives a User, running exactly from the start date to the end date the Admin chose. No payment is involved.

**Paid ad**
An ad placed under a subscription instead of a free slot. It uses one of the subscription's places and ends when the subscription ends.

**Place**
One of a subscription's ads, numbered 1, 2, 3. A rejected paid ad, or one deleted before it was ever approved, gives its place back. Not the same as a Slot, which belongs to the free allowance.

**Restricted category**
A category, with everything under it, where free ads cannot be posted. A package can unlock it.

**Grace period**
The 7 days after a subscription ends. Its stopped ads wait; if no new subscription brings them back, they are deleted.

**Stopped ad**
A paid ad that stopped because its subscription ended. It waits through the grace period and comes back through a new subscription, or is deleted when the grace period runs out.

**Choice window**
The 2 days a User has to choose which stopped ads come back when a new subscription has fewer places than the ads waiting. Without a choice, the oldest ads that fit come back.

**Free resubmit**
Sending a rejected paid ad back for review as a free ad, because its own subscription has ended or is full. The User chooses it; it never happens by itself.

**Notification**
A message about a change that concerns a User, shown in the app and sent by email in the User's language. The User sees a list, an unread count, and can mark one or all as read. Account and security emails (codes, password changes) are email only and are not notifications.

**Reminder**
A Notification sent at a set point before or after a date, such as seven days before a subscription ends. Each reminder is sent once for its subject and point, even if the schedule runs twice.

**Payment method**
A way to pay outside the platform, such as a mobile wallet, with instructions and an account number. The Admin turns each one on or off.

**Payment request**
A User's request to buy a package. It carries proof of payment, unless a coupon leaves nothing to pay. It is pending, approved, rejected or cancelled. Only the Admin approves or rejects it; only its owner cancels it while it is pending.

**Proof of payment**
The file a User sends with a payment request to show that they paid. It is kept and never deleted.

**Invoice**
The record of an approved payment request, with a sequential number. It never changes after it is issued. It is an internal document, not a tax invoice, and has no tax lines.

**Partner**
A business that made a coupon deal with 4Deal, such as a restaurant chain. A partner can be hidden. It has no login.

**Coupon**
One code a User enters when buying a package to get a discount. It belongs to one coupon batch and can be used a limited number of times, once per User.

**Coupon batch**
A set of coupons made at once for one partner, with the same discount, dates, packages and limits.

**Coupon use**
One claim on a coupon by a payment request. It is reserved when the request is sent, confirmed when the payment is approved, and released when the request is rejected or cancelled.

**Search index**
The copy of the visible live ads that the search engine holds. It is rebuilt from the ads and never edited by hand.

**Keyword search**
Finding ads by a word typed by a visitor. Arabic letter variants and digit forms count as the same.

**Filter**
A condition a visitor sets to narrow the ads: category, location, or a category field the Admin marked as filterable.

**Category page**
The list of live ads under a category. On a leaf category's page the order is pinned ads, then the queue, then free ads, newest first. A parent category's page is newest first.

**Featured**
The badge of an ad published under a subscription.

**New (an ad)**
The badge of an ad published less than 24 hours ago. A renewal counts as a new publication.

**Ad card**
The fixed short view of an ad in a list: first image, title, location, time since posting, price when there is one, and the Featured and New badges.

**Good review**
A review of an ad with 4 or 5 stars.

**Queue**
The paid ads of one leaf category whose package allows top of category, shown after the pinned ads and before the free ads. They take first place in turn.

**Turn**
The time one ad holds first place in its queue before it moves to the end. Its length is set by the Admin for all categories.

**Pin**
The Admin's choice to keep an ad from the queue at the top of its category, outside the rotation, until it is unpinned or leaves the queue.

**Nomination**
The owner's choice to offer a paid ad for the home slider, up to the package's number. The Admin decides whether it is placed.

**Home placement**
A period, to the hour, during which an ad appears in the home slider. Not the same as a Place.

**Override placement**
A home placement the Admin gives to any live ad, a free one included, outside the package rights. It ends only at its own end time.

**Home section**
One block of the home page: a banner, categories, the paid ads slider or a text block, with its order and visible period.

**Related ads**
Paid ads from the same leaf category, whose package allows it, shown on another ad's page.

**Static page**
A content page the Admin edits: About, Contact or FAQ. Terms and Privacy are legal documents, not static pages.

**Review**
A user's stars for an ad and, optionally, for its advertiser, with an optional comment. Only a user who revealed the ad's number may leave one, never the owner, and only one per ad. It is pending until the Admin approves or rejects it; only approved reviews show and count. An edit sends it back to pending.

**Advertiser rating**
The average of the advertiser stars across the approved reviews of all of an advertiser's ads. It keeps the stars of removed ads.

**Report**
A user's notice that an ad may be harmful, with a report reason and an optional note. It is open until the Admin handles it. A user has at most one open report per ad. Reports never change the ad by themselves.

**Report reason**
One entry of the list the Admin manages that a user picks from when reporting an ad.

**Report outcome**
What the Admin did with a handled report: dismissed, or ad suspended.
