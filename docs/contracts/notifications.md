# Notifications and type ownership

Core owns the inbox, recipients, actors, read status, timestamps, and deduplication.
The registered type owner controls subject semantics, visibility, text, and links.

## Single registration

Mandatory core services and functional modules contribute to the same notificationTypes
field in [Contributions](../../App/Core/Modules/Contributions.php).
[Registries](../../App/Core/Modules/Registries.php) verifies unique IDs and ownership.
Registration does not run SQL, open a session, or evaluate runtime callbacks.

[NotificationType](../../App/Core/Modules/NotificationType.php) declares:

- id: a globally unique, stable identifier of at most 40 characters;
- subject: none, optional, or required;
- hydrate: loads subjects in batches and verifies availability;
- target: a canonical internal link;
- message: localized plain text for the record;
- icon: the name of a shared icon;
- emailTemplate: an optional email template ID. Before sending, Mail requires the recipient's consent to email notifications regardless of the message language;
- hydrationGroup: an optional group for shared batch loading by one owner.

The registry supplies the owner identity; it is not duplicated on each row.
New types should use their owner's namespace. Published types such as
content_comment, content_like, and site_health_attention keep their IDs.

Example contribution from a new module; no callbacks run during registration:

```php
new NotificationType(
    id: 'orders.updated',
    hydrate: OrderNotifications::hydrate(...),
    target: OrderNotifications::target(...),
    subject: 'required',
    message: OrderNotifications::message(...),
    icon: 'file',
);
```

## Stored row

The table contains id, user_id, actor_id, type, subject_id, notification_key,
payload_json, read_at, created_at, and updated_at. Account relationships remain
actual foreign keys. A subject is a positive numeric ID whose meaning is determined
by its type; the database has no subject_type or link to a specific domain table.

For example, content_comment with subject_id 845 refers to a comment. Social finds
the associated post; the row does not store the post again. For follow events and
system health notifications, subject_id is empty; actor_id still identifies the actor.

Payload carries supplementary context, not a second authoritative copy of the
relationship. The producer selects a deduplication key in its own unambiguous
namespace. The key is unique per recipient. The (type, subject_id) index supports
subject cleanup.

## Writing and reading

[Delivery::record](../../App/Core/Notifications/Delivery.php) rejects unknown or
inactive types, invalid references, and missing required subjects before writing.
With refresh=false, duplicate delivery does not change the original read status
or row contents.

[Types](../../App/Core/Notifications/Types.php) batches hydration by owner and group.
Hydration preserves row IDs, count, and order. It adds only available data and must
not cause N+1 queries. The owner checks visibility, including the parent object and
publication time. Missing or hidden subjects do not expose their text.

[Resource](../../App/Core/Notifications/Resource.php) returns canonical data:
plain-text message, icon, URL, actor identity, and status. It does not send HTML,
component definitions, or translation identifiers. A shared component consumes these
data; core components do not have their own lists of Social or other domain types.

Records survive deactivation or removal of the owner. The resource then returns a
generic message and inbox link without domain text. New deliveries of that type are
rejected.

## Cleanup and history retention

Owners delete or merge subjects within their own transaction. Queries must also
scope by type so that identical IDs for an order, post, or comment do not identify
the same object. Installed but inactive owners participate in account cleanup.

### Compatibility with published history

The following conversion describes published migration history, not registration
or current runtime behavior. The [update guide](../operations/updates.md) governs
supported updates and checksums.

Core migration 002-subjects preserves original opaque references and the exact
original payload in a temporary payload_json envelope, adds subject_id, and removes
the historical content_id and comment_id columns. Core does not interpret them.
Social migration 003-notification-subjects converts only its own types and restores
the original payload. If an owner has no conversion for preserved historical
references, the envelope remains; removing columns does not discard the data.

IDs, deduplication keys, timestamps, and read status are preserved. Published
migration files and checksums remain unchanged. New installations use the current
`fresh-current.php` without Social columns. The conversion only runs during an
explicit installation or update.

## Targeted verification

The shared test registers system, Social, and sample module types the same way
and verifies the current schema, preservation of historical payloads, visibility,
and ID isolation:

- `php tests/run.php --only=tests/domains/notifications/inbox.php`

The test creates and removes only its own temporary MySQL databases on the local
service. Update scenarios verify conversions from supported installations as
described in the [test guide](../../tests/README.md#update-baseline). Verify the
related write-path, cleanup, and frontend scenarios as well.
