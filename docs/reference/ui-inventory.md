# Rejstřík UI

Generováno příkazem `python tools/assets/ui-inventory.py`. Pravidla viz [UI kontrakt](../contracts/ui-conventions.md).

Nejde o vizuální audit ani úplné ověření přístupnosti. CSS scanner je lexikální; opakované selektory jsou kandidáty ke kontrole, nikoli prokázané duplicity. Seznam JS metod zachycuje syntaxi `name: function`, ne všechny exporty.

188 definic komponent, 385 CSS tříd, 121 CSS importů, 106 JS souborů, 30 UI služeb, 0 PHP partialů.

## Deklarativní komponenty

| Název | Zdroj | Závislosti |
| --- | --- | --- |
| `users/admin-fields` | [App/Core/Identity/assets/components.json](../../App/Core/Identity/assets/components.json) | ui/field, ui/select, users/avatar-control |
| `users/admin-row` | [App/Core/Identity/assets/components.json](../../App/Core/Identity/assets/components.json) | ui/activation-action, ui/api-action, ui/modal-trigger, users/identity-row |
| `users/list` | [App/Core/Identity/assets/components.json](../../App/Core/Identity/assets/components.json) | ui/empty-state, ui/list-toolbar, ui/pagination, ui/sort-column, users/admin-row |
| `users/auth-form` | [App/Core/Identity/assets/components.json](../../App/Core/Identity/assets/components.json) | ui/captcha, ui/field |
| `users/auth-content` | [App/Core/Identity/assets/components.json](../../App/Core/Identity/assets/components.json) | ui/notice, users/auth-form, users/recovery-form |
| `users/filter-form` | [App/Core/Identity/assets/components.json](../../App/Core/Identity/assets/components.json) | ui/field, ui/select |
| `users/avatar-control` | [App/Core/Identity/assets/components.json](../../App/Core/Identity/assets/components.json) | ui/avatar-content |
| `users/logout-page` | [App/Core/Identity/assets/components.json](../../App/Core/Identity/assets/components.json) | — |
| `users/account-home` | [App/Core/Identity/assets/components.json](../../App/Core/Identity/assets/components.json) | ui/modal-trigger |
| `users/account-form` | [App/Core/Identity/assets/components.json](../../App/Core/Identity/assets/components.json) | ui/field, ui/select |
| `users/email-form` | [App/Core/Identity/assets/components.json](../../App/Core/Identity/assets/components.json) | ui/field |
| `users/password-form` | [App/Core/Identity/assets/components.json](../../App/Core/Identity/assets/components.json) | ui/field |
| `users/account-editor` | [App/Core/Identity/assets/components.json](../../App/Core/Identity/assets/components.json) | users/avatar-control |
| `users/avatar-upload` | [App/Core/Identity/assets/components.json](../../App/Core/Identity/assets/components.json) | — |
| `users/avatar-remove` | [App/Core/Identity/assets/components.json](../../App/Core/Identity/assets/components.json) | — |
| `users/avatar-save` | [App/Core/Identity/assets/components.json](../../App/Core/Identity/assets/components.json) | — |
| `users/avatar-actions` | [App/Core/Identity/assets/components.json](../../App/Core/Identity/assets/components.json) | ui/editor-actions |
| `users/avatar-editor` | [App/Core/Identity/assets/components.json](../../App/Core/Identity/assets/components.json) | — |
| `users/admin-form` | [App/Core/Identity/assets/components.json](../../App/Core/Identity/assets/components.json) | users/admin-fields |
| `users/menu` | [App/Core/Identity/assets/components.json](../../App/Core/Identity/assets/components.json) | ui/switcher |
| `users/identity-row` | [App/Core/Identity/assets/components.json](../../App/Core/Identity/assets/components.json) | ui/account-status, ui/avatar |
| `users/recovery-form` | [App/Core/Identity/assets/components.json](../../App/Core/Identity/assets/components.json) | ui/captcha, ui/field |
| `users/create-action` | [App/Core/Identity/assets/components.json](../../App/Core/Identity/assets/components.json) | ui/modal-trigger |
| `installation/steps` | [App/Core/Installation/assets/components.json](../../App/Core/Installation/assets/components.json) | — |
| `installation/language` | [App/Core/Installation/assets/components.json](../../App/Core/Installation/assets/components.json) | — |
| `installation/database` | [App/Core/Installation/assets/components.json](../../App/Core/Installation/assets/components.json) | ui/field |
| `installation/tables` | [App/Core/Installation/assets/components.json](../../App/Core/Installation/assets/components.json) | ui/notice |
| `installation/admin` | [App/Core/Installation/assets/components.json](../../App/Core/Installation/assets/components.json) | ui/field |
| `installation/done` | [App/Core/Installation/assets/components.json](../../App/Core/Installation/assets/components.json) | — |
| `installation/recovery` | [App/Core/Installation/assets/components.json](../../App/Core/Installation/assets/components.json) | — |
| `installation/page` | [App/Core/Installation/assets/components.json](../../App/Core/Installation/assets/components.json) | installation/admin, installation/database, installation/done, installation/language, installation/recovery, installation/steps, installation/tables, ui/notice |
| `notifications/copy` | [App/Core/Notifications/assets/components.json](../../App/Core/Notifications/assets/components.json) | — |
| `notifications/action` | [App/Core/Notifications/assets/components.json](../../App/Core/Notifications/assets/components.json) | — |
| `notifications/item` | [App/Core/Notifications/assets/components.json](../../App/Core/Notifications/assets/components.json) | notifications/action, notifications/copy, ui/avatar |
| `notifications/preview-item` | [App/Core/Notifications/assets/components.json](../../App/Core/Notifications/assets/components.json) | notifications/copy, ui/avatar |
| `notifications/items` | [App/Core/Notifications/assets/components.json](../../App/Core/Notifications/assets/components.json) | notifications/item, notifications/preview-item, ui/empty-state |
| `notifications/page` | [App/Core/Notifications/assets/components.json](../../App/Core/Notifications/assets/components.json) | notifications/items, ui/load-more |
| `notifications/menu` | [App/Core/Notifications/assets/components.json](../../App/Core/Notifications/assets/components.json) | notifications/items |
| `settings/sections` | [App/Core/Settings/assets/components.json](../../App/Core/Settings/assets/components.json) | settings/field |
| `settings/field` | [App/Core/Settings/assets/components.json](../../App/Core/Settings/assets/components.json) | settings/field, ui/help, ui/input |
| `settings/editor-form` | [App/Core/Settings/assets/components.json](../../App/Core/Settings/assets/components.json) | settings/sections |
| `scheduler/status` | [App/Core/Tasks/assets/components.json](../../App/Core/Tasks/assets/components.json) | ui/status-badge |
| `scheduler/list` | [App/Core/Tasks/assets/components.json](../../App/Core/Tasks/assets/components.json) | scheduler/icon, scheduler/name, scheduler/status, scheduler/task-row, ui/empty-state, ui/list-toolbar, ui/modal-trigger, ui/pagination, ui/sort-column |
| `scheduler/filter-form` | [App/Core/Tasks/assets/components.json](../../App/Core/Tasks/assets/components.json) | ui/select |
| `scheduler/run-detail` | [App/Core/Tasks/assets/components.json](../../App/Core/Tasks/assets/components.json) | scheduler/option, scheduler/status, ui/detail-table, ui/status-badge |
| `scheduler/name` | [App/Core/Tasks/assets/components.json](../../App/Core/Tasks/assets/components.json) | — |
| `scheduler/icon` | [App/Core/Tasks/assets/components.json](../../App/Core/Tasks/assets/components.json) | — |
| `scheduler/option` | [App/Core/Tasks/assets/components.json](../../App/Core/Tasks/assets/components.json) | — |
| `scheduler/actions` | [App/Core/Tasks/assets/components.json](../../App/Core/Tasks/assets/components.json) | — |
| `scheduler/administration` | [App/Core/Tasks/assets/components.json](../../App/Core/Tasks/assets/components.json) | ui/code-block, ui/help |
| `scheduler/task-row` | [App/Core/Tasks/assets/components.json](../../App/Core/Tasks/assets/components.json) | scheduler/icon, scheduler/name, scheduler/option, scheduler/status, ui/api-action |
| `scheduler/page` | [App/Core/Tasks/assets/components.json](../../App/Core/Tasks/assets/components.json) | — |
| `scheduler/configuration` | [App/Core/Tasks/assets/components.json](../../App/Core/Tasks/assets/components.json) | scheduler/administration |
| `scheduler/configuration-action` | [App/Core/Tasks/assets/components.json](../../App/Core/Tasks/assets/components.json) | ui/modal-trigger |
| `ui/menu-item` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | — |
| `ui/switcher` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | — |
| `ui/field` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | ui/help, ui/input |
| `ui/select` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | ui/help |
| `ui/pagination` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | ui/pagination-step |
| `ui/api-action` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | — |
| `ui/modal` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | — |
| `ui/captcha` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | — |
| `ui/search-form` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | ui/input |
| `ui/per-page` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | — |
| `ui/list-toolbar` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | ui/filter-trigger, ui/list-summary, ui/per-page, ui/search-form |
| `ui/avatar` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | ui/avatar-content |
| `ui/avatar-content` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | — |
| `ui/modal-trigger` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | — |
| `ui/admin-list` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | ui/filter-trigger |
| `ui/account-status` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | ui/status-badge |
| `ui/pagination-step` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | — |
| `ui/sort-heading` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | — |
| `ui/status-badge` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | — |
| `ui/stat-card` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | — |
| `ui/notice` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | — |
| `ui/empty-state` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | — |
| `ui/activation-action` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | ui/api-action |
| `ui/filter-trigger` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | — |
| `ui/filter-content` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | — |
| `ui/list-summary` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | ui/filter-chip |
| `ui/editor-refresh` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | — |
| `ui/editor-actions` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | — |
| `ui/filter-chip` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | — |
| `ui/load-more` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | — |
| `ui/action-label` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | — |
| `ui/dashboard` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | ui/dashboard-widget, ui/empty-state |
| `ui/account-title` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | ui/account-status |
| `ui/code-block` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | — |
| `ui/public-header` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | — |
| `ui/search-page` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | ui/empty-state |
| `ui/consent` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | — |
| `ui/privacy-page` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | — |
| `ui/module-activation` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | — |
| `ui/modules-page` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | ui/module-activation, ui/notice, ui/status-badge |
| `ui/help` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | — |
| `ui/input` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | — |
| `ui/public-workspace` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | — |
| `ui/cache-services` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | ui/cache-service |
| `ui/dashboard-widget` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | ui/avatar, ui/dashboard-metrics, ui/empty-state, ui/notice |
| `ui/cache-page` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | ui/detail-table, ui/help, ui/status-badge |
| `ui/cache-service` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | ui/detail-table, ui/notice, ui/status-badge |
| `ui/detail-table` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | ui/status-badge |
| `ui/dashboard-metrics` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | ui/dashboard-metric, ui/empty-state |
| `ui/sort-column` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | ui/sort-heading |
| `ui/button` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | — |
| `ui/filter-attributes` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | — |
| `ui/dashboard-metric` | [App/Core/Ui/assets/components.json](../../App/Core/Ui/assets/components.json) | — |
| `updates/actions` | [App/Core/Updates/assets/components.json](../../App/Core/Updates/assets/components.json) | ui/modal-trigger |
| `updates/page` | [App/Core/Updates/assets/components.json](../../App/Core/Updates/assets/components.json) | ui/empty-state, ui/notice |
| `users/following-profile` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | ui/avatar |
| `status/time` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | status/permalink, ui/action-label |
| `status/image` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | publishing/attached-image, status/permalink |
| `status/delete` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | ui/menu-item |
| `status/menu` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | status/delete, ui/menu-item |
| `status/manage` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | status/menu |
| `status/like` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | publishing/like |
| `status/actions` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | status/context, status/like, ui/action-label |
| `status/card` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | publishing/link, status/actions, status/body, status/image, status/manage, status/time, ui/avatar |
| `status/comment-form` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | publishing/comment-form |
| `status/comment` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | publishing/comment |
| `status/thread` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | status/comment, status/comment-form |
| `status/composer-body` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | publishing/editor, publishing/image-field, ui/avatar |
| `status/feed-more` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | ui/load-more |
| `status/context` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | — |
| `status/permalink` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | — |
| `status/body` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | publishing/segments |
| `bots/source-fields` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | ui/field, ui/select |
| `bots/sources` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | ui/account-status, ui/action-label, ui/activation-action, ui/api-action, ui/empty-state, ui/list-toolbar, ui/modal-trigger, ui/pagination, ui/sort-column |
| `bots/accounts` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | ui/activation-action, ui/api-action, ui/empty-state, ui/list-toolbar, ui/modal-trigger, ui/pagination, ui/sort-column, users/identity-row |
| `bots/runs` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | bots/run-status, ui/empty-state, ui/sort-column |
| `bots/run-status` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | ui/status-badge |
| `bots/posts` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | bots/post-source, ui/empty-state, ui/list-toolbar, ui/pagination, ui/sort-column, ui/status-badge |
| `bots/queue` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | bots/post-source, ui/account-status, ui/empty-state, ui/list-toolbar, ui/modal-trigger, ui/pagination, ui/sort-column |
| `bots/queue-filter-form` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | ui/filter-attributes, ui/select |
| `bots/post-source` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | — |
| `bots/source-preview` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | ui/notice |
| `bots/post-filter-form` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | ui/filter-attributes, ui/select |
| `bots/account-fields` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | ui/field |
| `bots/runs-list` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | bots/runs, ui/list-toolbar, ui/pagination |
| `bots/run-filter-form` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | ui/filter-attributes, ui/select |
| `bots/scheduler-run-detail` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | bots/run-status |
| `moderation/reports` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | moderation/report-reason, moderation/status, ui/empty-state, ui/list-toolbar, ui/modal-trigger, ui/pagination, ui/sort-column |
| `moderation/filter-form` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | ui/select |
| `moderation/history` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | moderation/report-reason, moderation/status, ui/empty-state, ui/modal-trigger |
| `moderation/report-preview` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | moderation/report-reason, moderation/status |
| `moderation/status` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | ui/status-badge |
| `site/sidebar` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | ui/avatar, ui/empty-state |
| `site/public-page` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | site/archive-actions, site/archive-filter, status/card, status/composer-body, status/feed-empty, status/feed-more, status/thread, ui/avatar-content, ui/notice, ui/switcher, users/avatar-control |
| `site/archive-filter` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | site/archive-filter-name, ui/menu-item |
| `site/archive-actions` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | site/archive-filter |
| `site/archive-filter-name` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | — |
| `status/comment-menu` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | status/menu |
| `bots/account-creation-fields` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | ui/field |
| `bots/account-filter-form` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | ui/filter-attributes, ui/select |
| `bots/source-filter-form` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | ui/filter-attributes, ui/select |
| `status/rss-image` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | — |
| `status/dialog-form` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | — |
| `status/report-fields` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | ui/field, ui/select |
| `status/edit-fields` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | status/composer-body |
| `status/comment-edit-fields` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | publishing/editor |
| `status/thread-dialog` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | status/card, status/thread |
| `status/embed-content` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | ui/code-block |
| `status/feed-empty` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | ui/empty-state, ui/notice |
| `moderation/detail-preview` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | status/card, status/thread |
| `bots/workspace` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | — |
| `bots/workspace-lists` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | — |
| `bots/workspace-form` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | bots/account-fields |
| `users/following-profiles` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | users/following-profile |
| `users/following-dialog` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | ui/load-more, users/following-profiles |
| `users/follow-label` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | — |
| `bots/source-preview-state` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | — |
| `site/privacy-section` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | — |
| `search/posts` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | status/card |
| `publishing/segments` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | publishing/segments |
| `publishing/link` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | publishing/link-image, publishing/link-summary |
| `publishing/link-summary` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | publishing/link-image |
| `publishing/editor` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | — |
| `publishing/image-field` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | — |
| `publishing/attached-image` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | — |
| `publishing/comment-form` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | publishing/editor, ui/avatar |
| `publishing/comment` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | publishing/comment, publishing/comment-form, publishing/like, publishing/segments, ui/avatar |
| `publishing/like` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | — |
| `publishing/discussion` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | publishing/comment, publishing/comment-form, publishing/like |
| `publishing/comment-history` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | — |
| `publishing/comment-replies` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | — |
| `publishing/link-image` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | — |
| `moderation/report-reason` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | — |
| `bots/source-create-action` | [modules/Social/assets/components.json](../../modules/Social/assets/components.json) | ui/modal-trigger |

## UI služby a metody zapsané jako `name: function`

Jde o syntaktický seznam; nezahrnuje všechny exporty a nerozhoduje o veřejnosti metody.
- [App/Core/Ui/assets/admin-resources.js](../../App/Core/Ui/assets/admin-resources.js): `url`, `apply`, `modal`, `result`, `hydrate`
- [App/Core/Ui/assets/ajax-bindings.js](../../App/Core/Ui/assets/ajax-bindings.js): `current`, `current`, `error`, `finish`
- [App/Core/Ui/assets/analytics.js](../../App/Core/Ui/assets/analytics.js):
- [App/Core/Ui/assets/avatar-rendering.js](../../App/Core/Ui/assets/avatar-rendering.js): `appendAvatar`
- [App/Core/Ui/assets/bootstrap.js](../../App/Core/Ui/assets/bootstrap.js):
- [App/Core/Ui/assets/cache-inspection.js](../../App/Core/Ui/assets/cache-inspection.js): `hydrate`, `dispose`
- [App/Core/Ui/assets/code-copy.js](../../App/Core/Ui/assets/code-copy.js): `init`
- [App/Core/Ui/assets/component-builders.js](../../App/Core/Ui/assets/component-builders.js): `text`, `field`, `select`, `hidden`, `button`, `form`, `dialog`, `editorActions`, `accountDialogTitle`, `formDialog`, `tabbedContent`, `pinDialogTabs`, `sectionedDialog`, `adminDialog`, `editorFrame`, `pagination`, `captcha`
- [App/Core/Ui/assets/confirm-actions.js](../../App/Core/Ui/assets/confirm-actions.js):
- [App/Core/Ui/assets/content-updates.js](../../App/Core/Ui/assets/content-updates.js): `replaceChildren`, `remove`, `replaceNode`
- [App/Core/Ui/assets/descriptions.js](../../App/Core/Ui/assets/descriptions.js):
- [App/Core/Ui/assets/dialog-history.js](../../App/Core/Ui/assets/dialog-history.js): `replaced`, `opened`, `closed`, `restore`, `leave`, `init`, `hydrate`
- [App/Core/Ui/assets/dialogs.js](../../App/Core/Ui/assets/dialogs.js): `create`
- [App/Core/Ui/assets/document-navigation.js](../../App/Core/Ui/assets/document-navigation.js):
- [App/Core/Ui/assets/filters.js](../../App/Core/Ui/assets/filters.js): `defaults`, `get`, `capture`, `restore`, `remove`, `dispose`, `init`
- [App/Core/Ui/assets/form-constraints.js](../../App/Core/Ui/assets/form-constraints.js):
- [App/Core/Ui/assets/form-requests.js](../../App/Core/Ui/assets/form-requests.js): `data`, `validate`, `setSubmitGuard`, `canSubmit`, `request`, `cancel`, `dispose`, `bind`
- [App/Core/Ui/assets/form-state.js](../../App/Core/Ui/assets/form-state.js):
- [App/Core/Ui/assets/global-search.js](../../App/Core/Ui/assets/global-search.js):
- [App/Core/Ui/assets/image-placeholders.js](../../App/Core/Ui/assets/image-placeholders.js):
- [App/Core/Ui/assets/image-selection.js](../../App/Core/Ui/assets/image-selection.js):
- [App/Core/Ui/assets/image-uploads.js](../../App/Core/Ui/assets/image-uploads.js):
- [App/Core/Ui/assets/language-suggestion.js](../../App/Core/Ui/assets/language-suggestion.js):
- [App/Core/Ui/assets/list-navigation.js](../../App/Core/Ui/assets/list-navigation.js): `preserve`, `register`, `isRead`, `result`, `url`
- [App/Core/Ui/assets/page-load.js](../../App/Core/Ui/assets/page-load.js):
- [App/Core/Ui/assets/popovers.js](../../App/Core/Ui/assets/popovers.js): `restoringFocus`, `capture`, `restore`, `init`, `dispose`
- [App/Core/Ui/assets/public.js](../../App/Core/Ui/assets/public.js):
- [App/Core/Ui/assets/tabs.js](../../App/Core/Ui/assets/tabs.js):
- [App/Core/Ui/assets/toasts.js](../../App/Core/Ui/assets/toasts.js):
- [App/Core/Ui/assets/tooltips.js](../../App/Core/Ui/assets/tooltips.js): `dispose`, `init`

## JavaScript — soubory, importy a vstupní body

Trasy označují přímé vstupní body manifestů. Další soubory se načítají přes importní graf; `bootstrap.js` připojuje společný builder automaticky.

| Soubor | Přímé importy | Vstupní trasy |
| --- | --- | --- |
| [App/Core/Identity/assets/admin.js](../../App/Core/Identity/assets/admin.js) | [App/Core/Identity/assets/index.js](../../App/Core/Identity/assets/index.js), [App/Core/Ui/assets/list-navigation.js](../../App/Core/Ui/assets/list-navigation.js) | admin |
| [App/Core/Identity/assets/authentication.js](../../App/Core/Identity/assets/authentication.js) | [App/Core/Ui/assets/runtime/modules.js](../../App/Core/Ui/assets/runtime/modules.js), [App/Core/Ui/assets/runtime/component-renderer.js](../../App/Core/Ui/assets/runtime/component-renderer.js), [App/Core/Ui/assets/component-builders.js](../../App/Core/Ui/assets/component-builders.js), [App/Core/Identity/assets/email-availability.js](../../App/Core/Identity/assets/email-availability.js) | access, admin, public |
| [App/Core/Identity/assets/avatar-editor.js](../../App/Core/Identity/assets/avatar-editor.js) | [App/Core/Ui/assets/runtime/dom-scope.js](../../App/Core/Ui/assets/runtime/dom-scope.js), [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js), [App/Core/Identity/assets/controller.js](../../App/Core/Identity/assets/controller.js), [App/Core/Ui/assets/dialogs.js](../../App/Core/Ui/assets/dialogs.js), [App/Core/Ui/assets/image-selection.js](../../App/Core/Ui/assets/image-selection.js), [App/Core/Ui/assets/toasts.js](../../App/Core/Ui/assets/toasts.js) | přes importy / společný runtime |
| [App/Core/Identity/assets/avatar-entry.js](../../App/Core/Identity/assets/avatar-entry.js) | [App/Core/Identity/assets/editor-controller.js](../../App/Core/Identity/assets/editor-controller.js), [App/Core/Identity/assets/avatar-editor.js](../../App/Core/Identity/assets/avatar-editor.js), [App/Core/Ui/assets/runtime/lifecycle.js](../../App/Core/Ui/assets/runtime/lifecycle.js) | /account, admin, public |
| [App/Core/Identity/assets/controller.js](../../App/Core/Identity/assets/controller.js) | [App/Core/Identity/assets/authentication.js](../../App/Core/Identity/assets/authentication.js), [App/Core/Ui/assets/content-updates.js](../../App/Core/Ui/assets/content-updates.js), [App/Core/Ui/assets/runtime/dates.js](../../App/Core/Ui/assets/runtime/dates.js), [App/Core/Ui/assets/runtime/component-renderer.js](../../App/Core/Ui/assets/runtime/component-renderer.js), [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js), [App/Core/Ui/assets/runtime/api-client.js](../../App/Core/Ui/assets/runtime/api-client.js), [App/Core/Ui/assets/runtime/i18n.js](../../App/Core/Ui/assets/runtime/i18n.js), [App/Core/Ui/assets/runtime/lifecycle.js](../../App/Core/Ui/assets/runtime/lifecycle.js), [App/Core/Ui/assets/avatar-rendering.js](../../App/Core/Ui/assets/avatar-rendering.js), [App/Core/Ui/assets/dialogs.js](../../App/Core/Ui/assets/dialogs.js), [App/Core/Ui/assets/component-builders.js](../../App/Core/Ui/assets/component-builders.js), [App/Core/Ui/assets/toasts.js](../../App/Core/Ui/assets/toasts.js) | přes importy / společný runtime |
| [App/Core/Identity/assets/editor-controller.js](../../App/Core/Identity/assets/editor-controller.js) | [App/Core/Identity/assets/authentication.js](../../App/Core/Identity/assets/authentication.js), [App/Core/Ui/assets/content-updates.js](../../App/Core/Ui/assets/content-updates.js), [App/Core/Ui/assets/runtime/dates.js](../../App/Core/Ui/assets/runtime/dates.js), [App/Core/Ui/assets/runtime/component-renderer.js](../../App/Core/Ui/assets/runtime/component-renderer.js), [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js), [App/Core/Ui/assets/runtime/api-client.js](../../App/Core/Ui/assets/runtime/api-client.js), [App/Core/Ui/assets/runtime/i18n.js](../../App/Core/Ui/assets/runtime/i18n.js), [App/Core/Ui/assets/runtime/lifecycle.js](../../App/Core/Ui/assets/runtime/lifecycle.js), [App/Core/Ui/assets/avatar-rendering.js](../../App/Core/Ui/assets/avatar-rendering.js), [App/Core/Ui/assets/dialogs.js](../../App/Core/Ui/assets/dialogs.js), [App/Core/Ui/assets/component-builders.js](../../App/Core/Ui/assets/component-builders.js), [App/Core/Ui/assets/toasts.js](../../App/Core/Ui/assets/toasts.js), [App/Core/Identity/assets/controller.js](../../App/Core/Identity/assets/controller.js) | přes importy / společný runtime |
| [App/Core/Identity/assets/email-availability.js](../../App/Core/Identity/assets/email-availability.js) | [App/Core/Ui/assets/runtime/dom-scope.js](../../App/Core/Ui/assets/runtime/dom-scope.js), [App/Core/Ui/assets/descriptions.js](../../App/Core/Ui/assets/descriptions.js), [App/Core/Ui/assets/runtime/deferred-request.js](../../App/Core/Ui/assets/runtime/deferred-request.js), [App/Core/Ui/assets/runtime/api-client.js](../../App/Core/Ui/assets/runtime/api-client.js), [App/Core/Ui/assets/runtime/lifecycle.js](../../App/Core/Ui/assets/runtime/lifecycle.js), [App/Core/Ui/assets/component-builders.js](../../App/Core/Ui/assets/component-builders.js), [App/Core/Ui/assets/form-state.js](../../App/Core/Ui/assets/form-state.js), [App/Core/Ui/assets/form-constraints.js](../../App/Core/Ui/assets/form-constraints.js) | přes importy / společný runtime |
| [App/Core/Identity/assets/index.js](../../App/Core/Identity/assets/index.js) | [App/Core/Identity/assets/user-menu.js](../../App/Core/Identity/assets/user-menu.js), [App/Core/Ui/assets/runtime/modules.js](../../App/Core/Ui/assets/runtime/modules.js), [App/Core/Identity/assets/controller.js](../../App/Core/Identity/assets/controller.js), [App/Core/Identity/assets/email-availability.js](../../App/Core/Identity/assets/email-availability.js) | /account, admin, public |
| [App/Core/Identity/assets/public.js](../../App/Core/Identity/assets/public.js) | [App/Core/Identity/assets/index.js](../../App/Core/Identity/assets/index.js) | /account, public |
| [App/Core/Identity/assets/user-menu.js](../../App/Core/Identity/assets/user-menu.js) | [App/Core/Ui/assets/runtime/api-client.js](../../App/Core/Ui/assets/runtime/api-client.js), [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js), [App/Core/Ui/assets/runtime/lifecycle.js](../../App/Core/Ui/assets/runtime/lifecycle.js), [App/Core/Ui/assets/toasts.js](../../App/Core/Ui/assets/toasts.js) | přes importy / společný runtime |
| [App/Core/Installation/assets/index.js](../../App/Core/Installation/assets/index.js) | [App/Core/Ui/assets/runtime/lifecycle.js](../../App/Core/Ui/assets/runtime/lifecycle.js), [App/Core/Ui/assets/form-requests.js](../../App/Core/Ui/assets/form-requests.js), [App/Core/Ui/assets/toasts.js](../../App/Core/Ui/assets/toasts.js) | /install |
| [App/Core/Notifications/assets/controller.js](../../App/Core/Notifications/assets/controller.js) | [App/Core/Ui/assets/runtime/dates.js](../../App/Core/Ui/assets/runtime/dates.js), [App/Core/Ui/assets/runtime/component-renderer.js](../../App/Core/Ui/assets/runtime/component-renderer.js), [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js), [App/Core/Ui/assets/runtime/api-client.js](../../App/Core/Ui/assets/runtime/api-client.js), [App/Core/Ui/assets/component-builders.js](../../App/Core/Ui/assets/component-builders.js), [App/Core/Ui/assets/toasts.js](../../App/Core/Ui/assets/toasts.js) | přes importy / společný runtime |
| [App/Core/Notifications/assets/index.js](../../App/Core/Notifications/assets/index.js) | [App/Core/Ui/assets/runtime/modules.js](../../App/Core/Ui/assets/runtime/modules.js), [App/Core/Notifications/assets/controller.js](../../App/Core/Notifications/assets/controller.js), [App/Core/Ui/assets/ajax-bindings.js](../../App/Core/Ui/assets/ajax-bindings.js) | /access/notifications, /notifications, admin, public |
| [App/Core/Notifications/assets/polling.js](../../App/Core/Notifications/assets/polling.js) | [App/Core/Ui/assets/runtime/dom-scope.js](../../App/Core/Ui/assets/runtime/dom-scope.js), [App/Core/Notifications/assets/controller.js](../../App/Core/Notifications/assets/controller.js), [App/Core/Ui/assets/popovers.js](../../App/Core/Ui/assets/popovers.js) | admin, public |
| [App/Core/Security/assets/captcha.js](../../App/Core/Security/assets/captcha.js) | [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js), [App/Core/Ui/assets/runtime/lifecycle.js](../../App/Core/Ui/assets/runtime/lifecycle.js) | přes importy / společný runtime |
| [App/Core/Security/assets/index.js](../../App/Core/Security/assets/index.js) | [App/Core/Security/assets/captcha.js](../../App/Core/Security/assets/captcha.js) | public |
| [App/Core/Settings/assets/controller.js](../../App/Core/Settings/assets/controller.js) | [App/Core/Ui/assets/image-uploads.js](../../App/Core/Ui/assets/image-uploads.js), [App/Core/Ui/assets/component-builders.js](../../App/Core/Ui/assets/component-builders.js), [App/Core/Ui/assets/runtime/modules.js](../../App/Core/Ui/assets/runtime/modules.js) | přes importy / společný runtime |
| [App/Core/Settings/assets/index.js](../../App/Core/Settings/assets/index.js) | [App/Core/Settings/assets/controller.js](../../App/Core/Settings/assets/controller.js) | admin |
| [App/Core/Tasks/assets/controller.js](../../App/Core/Tasks/assets/controller.js) | [App/Core/Ui/assets/content-updates.js](../../App/Core/Ui/assets/content-updates.js), [App/Core/Ui/assets/runtime/component-renderer.js](../../App/Core/Ui/assets/runtime/component-renderer.js), [App/Core/Ui/assets/runtime/dates.js](../../App/Core/Ui/assets/runtime/dates.js), [App/Core/Ui/assets/component-builders.js](../../App/Core/Ui/assets/component-builders.js) | přes importy / společný runtime |
| [App/Core/Tasks/assets/index.js](../../App/Core/Tasks/assets/index.js) | [App/Core/Ui/assets/runtime/modules.js](../../App/Core/Ui/assets/runtime/modules.js), [App/Core/Tasks/assets/controller.js](../../App/Core/Tasks/assets/controller.js), [App/Core/Ui/assets/list-navigation.js](../../App/Core/Ui/assets/list-navigation.js) | /admin/cron |
| [App/Core/Ui/assets/admin/index.js](../../App/Core/Ui/assets/admin/index.js) | [App/Core/Ui/assets/admin/navigation.js](../../App/Core/Ui/assets/admin/navigation.js), [App/Core/Ui/assets/admin-resources.js](../../App/Core/Ui/assets/admin-resources.js) | admin |
| [App/Core/Ui/assets/admin/module-packages.js](../../App/Core/Ui/assets/admin/module-packages.js) | [App/Core/Ui/assets/runtime/modules.js](../../App/Core/Ui/assets/runtime/modules.js), [App/Core/Ui/assets/component-builders.js](../../App/Core/Ui/assets/component-builders.js) | /admin/modules |
| [App/Core/Ui/assets/admin/navigation.js](../../App/Core/Ui/assets/admin/navigation.js) | [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js), [App/Core/Ui/assets/runtime/lifecycle.js](../../App/Core/Ui/assets/runtime/lifecycle.js) | přes importy / společný runtime |
| [App/Core/Ui/assets/admin-resources.js](../../App/Core/Ui/assets/admin-resources.js) | [App/Core/Ui/assets/component-builders.js](../../App/Core/Ui/assets/component-builders.js), [App/Core/Ui/assets/filters.js](../../App/Core/Ui/assets/filters.js), [App/Core/Ui/assets/content-updates.js](../../App/Core/Ui/assets/content-updates.js), [App/Core/Ui/assets/list-navigation.js](../../App/Core/Ui/assets/list-navigation.js), [App/Core/Ui/assets/runtime/modules.js](../../App/Core/Ui/assets/runtime/modules.js) | přes importy / společný runtime |
| [App/Core/Ui/assets/ajax-bindings.js](../../App/Core/Ui/assets/ajax-bindings.js) | [App/Core/Ui/assets/list-navigation.js](../../App/Core/Ui/assets/list-navigation.js), [App/Core/Ui/assets/runtime/request-lifecycle.js](../../App/Core/Ui/assets/runtime/request-lifecycle.js), [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js), [App/Core/Ui/assets/runtime/api-client.js](../../App/Core/Ui/assets/runtime/api-client.js), [App/Core/Ui/assets/runtime/i18n.js](../../App/Core/Ui/assets/runtime/i18n.js), [App/Core/Ui/assets/runtime/lifecycle.js](../../App/Core/Ui/assets/runtime/lifecycle.js), [App/Core/Ui/assets/runtime/modules.js](../../App/Core/Ui/assets/runtime/modules.js), [App/Core/Ui/assets/runtime/navigation.js](../../App/Core/Ui/assets/runtime/navigation.js), [App/Core/Ui/assets/confirm-actions.js](../../App/Core/Ui/assets/confirm-actions.js), [App/Core/Ui/assets/dialogs.js](../../App/Core/Ui/assets/dialogs.js), [App/Core/Ui/assets/component-builders.js](../../App/Core/Ui/assets/component-builders.js), [App/Core/Ui/assets/form-state.js](../../App/Core/Ui/assets/form-state.js), [App/Core/Ui/assets/form-requests.js](../../App/Core/Ui/assets/form-requests.js), [App/Core/Ui/assets/toasts.js](../../App/Core/Ui/assets/toasts.js) | access, admin, public |
| [App/Core/Ui/assets/analytics.js](../../App/Core/Ui/assets/analytics.js) | [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js), [App/Core/Ui/assets/runtime/lifecycle.js](../../App/Core/Ui/assets/runtime/lifecycle.js) | přes importy / společný runtime |
| [App/Core/Ui/assets/avatar-rendering.js](../../App/Core/Ui/assets/avatar-rendering.js) | [App/Core/Ui/assets/runtime/component-renderer.js](../../App/Core/Ui/assets/runtime/component-renderer.js), [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js), [App/Core/Ui/assets/runtime/lifecycle.js](../../App/Core/Ui/assets/runtime/lifecycle.js), [App/Core/Ui/assets/component-builders.js](../../App/Core/Ui/assets/component-builders.js) | přes importy / společný runtime |
| [App/Core/Ui/assets/bootstrap.js](../../App/Core/Ui/assets/bootstrap.js) | [App/Core/Ui/assets/runtime/lifecycle.js](../../App/Core/Ui/assets/runtime/lifecycle.js), [App/Core/Ui/assets/runtime/modules.js](../../App/Core/Ui/assets/runtime/modules.js), [App/Core/Ui/assets/runtime/navigation.js](../../App/Core/Ui/assets/runtime/navigation.js) | přes importy / společný runtime |
| [App/Core/Ui/assets/cache-inspection.js](../../App/Core/Ui/assets/cache-inspection.js) | [App/Core/Ui/assets/runtime/lifecycle.js](../../App/Core/Ui/assets/runtime/lifecycle.js), [App/Core/Ui/assets/runtime/i18n.js](../../App/Core/Ui/assets/runtime/i18n.js) | /admin/cache |
| [App/Core/Ui/assets/code-copy.js](../../App/Core/Ui/assets/code-copy.js) | [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js), [App/Core/Ui/assets/runtime/icons.js](../../App/Core/Ui/assets/runtime/icons.js), [App/Core/Ui/assets/runtime/i18n.js](../../App/Core/Ui/assets/runtime/i18n.js), [App/Core/Ui/assets/runtime/lifecycle.js](../../App/Core/Ui/assets/runtime/lifecycle.js), [App/Core/Ui/assets/toasts.js](../../App/Core/Ui/assets/toasts.js) | * |
| [App/Core/Ui/assets/component-builders.js](../../App/Core/Ui/assets/component-builders.js) | [App/Core/Ui/assets/runtime/component-renderer.js](../../App/Core/Ui/assets/runtime/component-renderer.js), [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js), [App/Core/Ui/assets/runtime/i18n.js](../../App/Core/Ui/assets/runtime/i18n.js), [App/Core/Ui/assets/runtime/icons.js](../../App/Core/Ui/assets/runtime/icons.js), [App/Core/Ui/assets/runtime/lifecycle.js](../../App/Core/Ui/assets/runtime/lifecycle.js), [App/Core/Ui/assets/dialogs.js](../../App/Core/Ui/assets/dialogs.js) | přes importy / společný runtime |
| [App/Core/Ui/assets/confirm-actions.js](../../App/Core/Ui/assets/confirm-actions.js) | [App/Core/Ui/assets/runtime/lifecycle.js](../../App/Core/Ui/assets/runtime/lifecycle.js), [App/Core/Ui/assets/dialogs.js](../../App/Core/Ui/assets/dialogs.js) | access, admin, public |
| [App/Core/Ui/assets/content-updates.js](../../App/Core/Ui/assets/content-updates.js) | [App/Core/Ui/assets/runtime/lifecycle.js](../../App/Core/Ui/assets/runtime/lifecycle.js) | přes importy / společný runtime |
| [App/Core/Ui/assets/descriptions.js](../../App/Core/Ui/assets/descriptions.js) | [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js) | přes importy / společný runtime |
| [App/Core/Ui/assets/dialog-history.js](../../App/Core/Ui/assets/dialog-history.js) | [App/Core/Ui/assets/runtime/navigation.js](../../App/Core/Ui/assets/runtime/navigation.js), [App/Core/Ui/assets/runtime/lifecycle.js](../../App/Core/Ui/assets/runtime/lifecycle.js), [App/Core/Ui/assets/tabs.js](../../App/Core/Ui/assets/tabs.js) | přes importy / společný runtime |
| [App/Core/Ui/assets/dialogs.js](../../App/Core/Ui/assets/dialogs.js) | [App/Core/Ui/assets/dialog-history.js](../../App/Core/Ui/assets/dialog-history.js), [App/Core/Ui/assets/runtime/component-renderer.js](../../App/Core/Ui/assets/runtime/component-renderer.js), [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js), [App/Core/Ui/assets/runtime/api-client.js](../../App/Core/Ui/assets/runtime/api-client.js), [App/Core/Ui/assets/runtime/i18n.js](../../App/Core/Ui/assets/runtime/i18n.js), [App/Core/Ui/assets/runtime/icons.js](../../App/Core/Ui/assets/runtime/icons.js), [App/Core/Ui/assets/runtime/lifecycle.js](../../App/Core/Ui/assets/runtime/lifecycle.js), [App/Core/Ui/assets/runtime/modules.js](../../App/Core/Ui/assets/runtime/modules.js), [App/Core/Ui/assets/form-state.js](../../App/Core/Ui/assets/form-state.js), [App/Core/Ui/assets/form-requests.js](../../App/Core/Ui/assets/form-requests.js) | přes importy / společný runtime |
| [App/Core/Ui/assets/document-navigation.js](../../App/Core/Ui/assets/document-navigation.js) | [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js) | přes importy / společný runtime |
| [App/Core/Ui/assets/filters.js](../../App/Core/Ui/assets/filters.js) | [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js), [App/Core/Ui/assets/runtime/lifecycle.js](../../App/Core/Ui/assets/runtime/lifecycle.js), [App/Core/Ui/assets/runtime/component-renderer.js](../../App/Core/Ui/assets/runtime/component-renderer.js), [App/Core/Ui/assets/popovers.js](../../App/Core/Ui/assets/popovers.js), [App/Core/Ui/assets/form-requests.js](../../App/Core/Ui/assets/form-requests.js) | přes importy / společný runtime |
| [App/Core/Ui/assets/form-constraints.js](../../App/Core/Ui/assets/form-constraints.js) | [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js), [App/Core/Ui/assets/runtime/lifecycle.js](../../App/Core/Ui/assets/runtime/lifecycle.js), [App/Core/Ui/assets/form-requests.js](../../App/Core/Ui/assets/form-requests.js) | přes importy / společný runtime |
| [App/Core/Ui/assets/form-requests.js](../../App/Core/Ui/assets/form-requests.js) | [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js), [App/Core/Ui/assets/runtime/api-client.js](../../App/Core/Ui/assets/runtime/api-client.js), [App/Core/Ui/assets/runtime/urls.js](../../App/Core/Ui/assets/runtime/urls.js) | přes importy / společný runtime |
| [App/Core/Ui/assets/form-state.js](../../App/Core/Ui/assets/form-state.js) | [App/Core/Ui/assets/descriptions.js](../../App/Core/Ui/assets/descriptions.js), [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js), [App/Core/Ui/assets/runtime/lifecycle.js](../../App/Core/Ui/assets/runtime/lifecycle.js), [App/Core/Ui/assets/runtime/navigation.js](../../App/Core/Ui/assets/runtime/navigation.js), [App/Core/Ui/assets/form-requests.js](../../App/Core/Ui/assets/form-requests.js), [App/Core/Ui/assets/tabs.js](../../App/Core/Ui/assets/tabs.js) | přes importy / společný runtime |
| [App/Core/Ui/assets/global-search.js](../../App/Core/Ui/assets/global-search.js) | [App/Core/Ui/assets/runtime/dom-scope.js](../../App/Core/Ui/assets/runtime/dom-scope.js), [App/Core/Ui/assets/runtime/deferred-request.js](../../App/Core/Ui/assets/runtime/deferred-request.js), [App/Core/Ui/assets/runtime/dates.js](../../App/Core/Ui/assets/runtime/dates.js), [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js), [App/Core/Ui/assets/runtime/api-client.js](../../App/Core/Ui/assets/runtime/api-client.js), [App/Core/Ui/assets/runtime/i18n.js](../../App/Core/Ui/assets/runtime/i18n.js), [App/Core/Ui/assets/runtime/lifecycle.js](../../App/Core/Ui/assets/runtime/lifecycle.js), [App/Core/Ui/assets/runtime/navigation.js](../../App/Core/Ui/assets/runtime/navigation.js), [App/Core/Ui/assets/avatar-rendering.js](../../App/Core/Ui/assets/avatar-rendering.js), [App/Core/Ui/assets/dialogs.js](../../App/Core/Ui/assets/dialogs.js), [App/Core/Ui/assets/component-builders.js](../../App/Core/Ui/assets/component-builders.js), [App/Core/Ui/assets/popovers.js](../../App/Core/Ui/assets/popovers.js) | přes importy / společný runtime |
| [App/Core/Ui/assets/image-placeholders.js](../../App/Core/Ui/assets/image-placeholders.js) | [App/Core/Ui/assets/runtime/lifecycle.js](../../App/Core/Ui/assets/runtime/lifecycle.js) | * |
| [App/Core/Ui/assets/image-selection.js](../../App/Core/Ui/assets/image-selection.js) | [App/Core/Ui/assets/image-uploads.js](../../App/Core/Ui/assets/image-uploads.js) | přes importy / společný runtime |
| [App/Core/Ui/assets/image-uploads.js](../../App/Core/Ui/assets/image-uploads.js) | [App/Core/Ui/assets/runtime/dom-scope.js](../../App/Core/Ui/assets/runtime/dom-scope.js), [App/Core/Ui/assets/form-requests.js](../../App/Core/Ui/assets/form-requests.js), [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js), [App/Core/Ui/assets/runtime/lifecycle.js](../../App/Core/Ui/assets/runtime/lifecycle.js), [App/Core/Ui/assets/toasts.js](../../App/Core/Ui/assets/toasts.js) | přes importy / společný runtime |
| [App/Core/Ui/assets/language-suggestion.js](../../App/Core/Ui/assets/language-suggestion.js) | [App/Core/Ui/assets/popovers.js](../../App/Core/Ui/assets/popovers.js), [App/Core/Ui/assets/runtime/lifecycle.js](../../App/Core/Ui/assets/runtime/lifecycle.js) | přes importy / společný runtime |
| [App/Core/Ui/assets/list-navigation.js](../../App/Core/Ui/assets/list-navigation.js) | [App/Core/Ui/assets/runtime/navigation.js](../../App/Core/Ui/assets/runtime/navigation.js), [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js), [App/Core/Ui/assets/runtime/request-lifecycle.js](../../App/Core/Ui/assets/runtime/request-lifecycle.js), [App/Core/Ui/assets/runtime/lifecycle.js](../../App/Core/Ui/assets/runtime/lifecycle.js) | přes importy / společný runtime |
| [App/Core/Ui/assets/page-load.js](../../App/Core/Ui/assets/page-load.js) | [App/Core/Ui/assets/runtime/request-lifecycle.js](../../App/Core/Ui/assets/runtime/request-lifecycle.js), [App/Core/Ui/assets/runtime/api-client.js](../../App/Core/Ui/assets/runtime/api-client.js), [App/Core/Ui/assets/component-builders.js](../../App/Core/Ui/assets/component-builders.js) | přes importy / společný runtime |
| [App/Core/Ui/assets/popovers.js](../../App/Core/Ui/assets/popovers.js) | [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js), [App/Core/Ui/assets/runtime/lifecycle.js](../../App/Core/Ui/assets/runtime/lifecycle.js) | * |
| [App/Core/Ui/assets/public.js](../../App/Core/Ui/assets/public.js) | [App/Core/Ui/assets/runtime/modules.js](../../App/Core/Ui/assets/runtime/modules.js), [App/Core/Ui/assets/analytics.js](../../App/Core/Ui/assets/analytics.js), [App/Core/Ui/assets/language-suggestion.js](../../App/Core/Ui/assets/language-suggestion.js), [App/Core/Ui/assets/global-search.js](../../App/Core/Ui/assets/global-search.js) | /search/all, public |
| [App/Core/Ui/assets/runtime/api-client.js](../../App/Core/Ui/assets/runtime/api-client.js) | [App/Core/Ui/assets/runtime/i18n.js](../../App/Core/Ui/assets/runtime/i18n.js), [App/Core/Ui/assets/runtime/urls.js](../../App/Core/Ui/assets/runtime/urls.js) | přes importy / společný runtime |
| [App/Core/Ui/assets/runtime/component-renderer.js](../../App/Core/Ui/assets/runtime/component-renderer.js) | [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js), [App/Core/Ui/assets/runtime/api-client.js](../../App/Core/Ui/assets/runtime/api-client.js), [App/Core/Ui/assets/runtime/i18n.js](../../App/Core/Ui/assets/runtime/i18n.js), [App/Core/Ui/assets/runtime/icons.js](../../App/Core/Ui/assets/runtime/icons.js) | přes importy / společný runtime |
| [App/Core/Ui/assets/runtime/dates.js](../../App/Core/Ui/assets/runtime/dates.js) | [App/Core/Ui/assets/runtime/i18n.js](../../App/Core/Ui/assets/runtime/i18n.js) | access, admin, public |
| [App/Core/Ui/assets/runtime/deferred-request.js](../../App/Core/Ui/assets/runtime/deferred-request.js) | [App/Core/Ui/assets/runtime/request-lifecycle.js](../../App/Core/Ui/assets/runtime/request-lifecycle.js) | přes importy / společný runtime |
| [App/Core/Ui/assets/runtime/deferred.js](../../App/Core/Ui/assets/runtime/deferred.js) | [App/Core/Ui/assets/runtime/lifecycle.js](../../App/Core/Ui/assets/runtime/lifecycle.js), [App/Core/Ui/assets/runtime/modules.js](../../App/Core/Ui/assets/runtime/modules.js) | přes importy / společný runtime |
| [App/Core/Ui/assets/runtime/dom-scope.js](../../App/Core/Ui/assets/runtime/dom-scope.js) | [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js) | přes importy / společný runtime |
| [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js) | [App/Core/Ui/assets/runtime/urls.js](../../App/Core/Ui/assets/runtime/urls.js) | přes importy / společný runtime |
| [App/Core/Ui/assets/runtime/i18n.js](../../App/Core/Ui/assets/runtime/i18n.js) |  | přes importy / společný runtime |
| [App/Core/Ui/assets/runtime/icons.js](../../App/Core/Ui/assets/runtime/icons.js) |  | přes importy / společný runtime |
| [App/Core/Ui/assets/runtime/lifecycle.js](../../App/Core/Ui/assets/runtime/lifecycle.js) |  | přes importy / společný runtime |
| [App/Core/Ui/assets/runtime/modules.js](../../App/Core/Ui/assets/runtime/modules.js) | [App/Core/Ui/assets/runtime/lifecycle.js](../../App/Core/Ui/assets/runtime/lifecycle.js) | přes importy / společný runtime |
| [App/Core/Ui/assets/runtime/navigation.js](../../App/Core/Ui/assets/runtime/navigation.js) | [App/Core/Ui/assets/runtime/urls.js](../../App/Core/Ui/assets/runtime/urls.js), [App/Core/Ui/assets/runtime/request-lifecycle.js](../../App/Core/Ui/assets/runtime/request-lifecycle.js), [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js), [App/Core/Ui/assets/runtime/api-client.js](../../App/Core/Ui/assets/runtime/api-client.js), [App/Core/Ui/assets/runtime/lifecycle.js](../../App/Core/Ui/assets/runtime/lifecycle.js) | přes importy / společný runtime |
| [App/Core/Ui/assets/runtime/page-navigation.js](../../App/Core/Ui/assets/runtime/page-navigation.js) | [App/Core/Ui/assets/runtime/navigation.js](../../App/Core/Ui/assets/runtime/navigation.js), [App/Core/Ui/assets/runtime/lifecycle.js](../../App/Core/Ui/assets/runtime/lifecycle.js) | přes importy / společný runtime |
| [App/Core/Ui/assets/runtime/request-lifecycle.js](../../App/Core/Ui/assets/runtime/request-lifecycle.js) | [App/Core/Ui/assets/runtime/lifecycle.js](../../App/Core/Ui/assets/runtime/lifecycle.js) | přes importy / společný runtime |
| [App/Core/Ui/assets/runtime/urls.js](../../App/Core/Ui/assets/runtime/urls.js) |  | přes importy / společný runtime |
| [App/Core/Ui/assets/tabs.js](../../App/Core/Ui/assets/tabs.js) | [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js), [App/Core/Ui/assets/runtime/lifecycle.js](../../App/Core/Ui/assets/runtime/lifecycle.js) | * |
| [App/Core/Ui/assets/toasts.js](../../App/Core/Ui/assets/toasts.js) | [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js), [App/Core/Ui/assets/runtime/i18n.js](../../App/Core/Ui/assets/runtime/i18n.js), [App/Core/Ui/assets/runtime/icons.js](../../App/Core/Ui/assets/runtime/icons.js), [App/Core/Ui/assets/runtime/lifecycle.js](../../App/Core/Ui/assets/runtime/lifecycle.js) | * |
| [App/Core/Ui/assets/tooltips.js](../../App/Core/Ui/assets/tooltips.js) | [App/Core/Ui/assets/descriptions.js](../../App/Core/Ui/assets/descriptions.js), [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js), [App/Core/Ui/assets/runtime/lifecycle.js](../../App/Core/Ui/assets/runtime/lifecycle.js) | * |
| [App/Core/Updates/assets/index.js](../../App/Core/Updates/assets/index.js) | [App/Core/Ui/assets/runtime/modules.js](../../App/Core/Ui/assets/runtime/modules.js), [App/Core/Ui/assets/component-builders.js](../../App/Core/Ui/assets/component-builders.js) | /admin/updates |
| [modules/Social/assets/bots/controller.js](../../modules/Social/assets/bots/controller.js) | [App/Core/Ui/assets/content-updates.js](../../App/Core/Ui/assets/content-updates.js), [App/Core/Ui/assets/list-navigation.js](../../App/Core/Ui/assets/list-navigation.js), [App/Core/Ui/assets/runtime/dates.js](../../App/Core/Ui/assets/runtime/dates.js), [App/Core/Ui/assets/runtime/component-renderer.js](../../App/Core/Ui/assets/runtime/component-renderer.js), [App/Core/Ui/assets/runtime/api-client.js](../../App/Core/Ui/assets/runtime/api-client.js), [App/Core/Ui/assets/avatar-rendering.js](../../App/Core/Ui/assets/avatar-rendering.js), [App/Core/Ui/assets/dialogs.js](../../App/Core/Ui/assets/dialogs.js), [App/Core/Ui/assets/component-builders.js](../../App/Core/Ui/assets/component-builders.js), [App/Core/Ui/assets/filters.js](../../App/Core/Ui/assets/filters.js), [App/Core/Ui/assets/form-state.js](../../App/Core/Ui/assets/form-state.js), [App/Core/Ui/assets/form-requests.js](../../App/Core/Ui/assets/form-requests.js), [App/Core/Ui/assets/toasts.js](../../App/Core/Ui/assets/toasts.js), [modules/Social/assets/bots/source-preview.js](../../modules/Social/assets/bots/source-preview.js), [modules/Social/assets/bots/workspace.js](../../modules/Social/assets/bots/workspace.js) | přes importy / společný runtime |
| [modules/Social/assets/bots/index.js](../../modules/Social/assets/bots/index.js) | [App/Core/Ui/assets/runtime/modules.js](../../App/Core/Ui/assets/runtime/modules.js), [modules/Social/assets/bots/controller.js](../../modules/Social/assets/bots/controller.js), [App/Core/Ui/assets/list-navigation.js](../../App/Core/Ui/assets/list-navigation.js) | /admin/social/bots |
| [modules/Social/assets/bots/source-preview.js](../../modules/Social/assets/bots/source-preview.js) | [App/Core/Ui/assets/runtime/lifecycle.js](../../App/Core/Ui/assets/runtime/lifecycle.js), [App/Core/Ui/assets/runtime/component-renderer.js](../../App/Core/Ui/assets/runtime/component-renderer.js), [App/Core/Ui/assets/component-builders.js](../../App/Core/Ui/assets/component-builders.js), [App/Core/Ui/assets/form-requests.js](../../App/Core/Ui/assets/form-requests.js) | přes importy / společný runtime |
| [modules/Social/assets/bots/workspace.js](../../modules/Social/assets/bots/workspace.js) | [App/Core/Ui/assets/content-updates.js](../../App/Core/Ui/assets/content-updates.js), [App/Core/Ui/assets/list-navigation.js](../../App/Core/Ui/assets/list-navigation.js), [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js), [App/Core/Ui/assets/runtime/api-client.js](../../App/Core/Ui/assets/runtime/api-client.js), [App/Core/Ui/assets/component-builders.js](../../App/Core/Ui/assets/component-builders.js), [App/Core/Ui/assets/filters.js](../../App/Core/Ui/assets/filters.js), [App/Core/Ui/assets/tabs.js](../../App/Core/Ui/assets/tabs.js) | přes importy / společný runtime |
| [modules/Social/assets/content/comments.js](../../modules/Social/assets/content/comments.js) | [modules/Social/assets/content/reactions.js](../../modules/Social/assets/content/reactions.js), [App/Core/Ui/assets/component-builders.js](../../App/Core/Ui/assets/component-builders.js), [App/Core/Ui/assets/runtime/dates.js](../../App/Core/Ui/assets/runtime/dates.js), [App/Core/Ui/assets/content-updates.js](../../App/Core/Ui/assets/content-updates.js), [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js), [modules/Social/assets/content/runtime.js](../../modules/Social/assets/content/runtime.js), [App/Core/Ui/assets/dialogs.js](../../App/Core/Ui/assets/dialogs.js) | přes importy / společný runtime |
| [modules/Social/assets/content/discussion.js](../../modules/Social/assets/content/discussion.js) | [App/Core/Ui/assets/runtime/modules.js](../../App/Core/Ui/assets/runtime/modules.js), [App/Core/Ui/assets/component-builders.js](../../App/Core/Ui/assets/component-builders.js), [App/Core/Ui/assets/content-updates.js](../../App/Core/Ui/assets/content-updates.js), [modules/Social/assets/content/comments.js](../../modules/Social/assets/content/comments.js), [modules/Social/assets/content/editor-entry.js](../../modules/Social/assets/content/editor-entry.js) | přes importy / společný runtime |
| [modules/Social/assets/content/editor-entry.js](../../modules/Social/assets/content/editor-entry.js) | [App/Core/Ui/assets/runtime/dom-scope.js](../../App/Core/Ui/assets/runtime/dom-scope.js), [App/Core/Ui/assets/runtime/modules.js](../../App/Core/Ui/assets/runtime/modules.js), [modules/Social/assets/content/editor.js](../../modules/Social/assets/content/editor.js), [modules/Social/assets/content/media.js](../../modules/Social/assets/content/media.js) | /admin/social/bots |
| [modules/Social/assets/content/editor.js](../../modules/Social/assets/content/editor.js) | [App/Core/Ui/assets/runtime/dom-scope.js](../../App/Core/Ui/assets/runtime/dom-scope.js), [App/Core/Ui/assets/runtime/deferred-request.js](../../App/Core/Ui/assets/runtime/deferred-request.js), [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js), [App/Core/Ui/assets/runtime/api-client.js](../../App/Core/Ui/assets/runtime/api-client.js), [App/Core/Ui/assets/runtime/navigation.js](../../App/Core/Ui/assets/runtime/navigation.js), [modules/Social/assets/content/runtime.js](../../modules/Social/assets/content/runtime.js), [App/Core/Ui/assets/avatar-rendering.js](../../App/Core/Ui/assets/avatar-rendering.js), [App/Core/Ui/assets/component-builders.js](../../App/Core/Ui/assets/component-builders.js) | přes importy / společný runtime |
| [modules/Social/assets/content/index.js](../../modules/Social/assets/content/index.js) | [modules/Social/assets/content/presentation.js](../../modules/Social/assets/content/presentation.js) | přes importy / společný runtime |
| [modules/Social/assets/content/media-preview.js](../../modules/Social/assets/content/media-preview.js) | [App/Core/Ui/assets/runtime/modules.js](../../App/Core/Ui/assets/runtime/modules.js), [modules/Social/assets/content/media.js](../../modules/Social/assets/content/media.js) | /admin/social/moderation |
| [modules/Social/assets/content/media.js](../../modules/Social/assets/content/media.js) | [App/Core/Ui/assets/runtime/dom-scope.js](../../App/Core/Ui/assets/runtime/dom-scope.js), [App/Core/Ui/assets/runtime/i18n.js](../../App/Core/Ui/assets/runtime/i18n.js), [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js), [App/Core/Ui/assets/runtime/navigation.js](../../App/Core/Ui/assets/runtime/navigation.js), [modules/Social/assets/content/runtime.js](../../modules/Social/assets/content/runtime.js), [App/Core/Ui/assets/image-selection.js](../../App/Core/Ui/assets/image-selection.js), [App/Core/Ui/assets/toasts.js](../../App/Core/Ui/assets/toasts.js) | přes importy / společný runtime |
| [modules/Social/assets/content/presentation.js](../../modules/Social/assets/content/presentation.js) | [App/Core/Ui/assets/runtime/dom-scope.js](../../App/Core/Ui/assets/runtime/dom-scope.js), [App/Core/Ui/assets/runtime/modules.js](../../App/Core/Ui/assets/runtime/modules.js), [modules/Social/assets/content/media.js](../../modules/Social/assets/content/media.js), [modules/Social/assets/content/translation.js](../../modules/Social/assets/content/translation.js) | přes importy / společný runtime |
| [modules/Social/assets/content/reactions.js](../../modules/Social/assets/content/reactions.js) | [modules/Social/assets/content/runtime.js](../../modules/Social/assets/content/runtime.js) | přes importy / společný runtime |
| [modules/Social/assets/content/runtime.js](../../modules/Social/assets/content/runtime.js) | [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js) | přes importy / společný runtime |
| [modules/Social/assets/content/translation.js](../../modules/Social/assets/content/translation.js) | [App/Core/Ui/assets/runtime/dom-scope.js](../../App/Core/Ui/assets/runtime/dom-scope.js), [App/Core/Ui/assets/runtime/i18n.js](../../App/Core/Ui/assets/runtime/i18n.js), [App/Core/Ui/assets/runtime/icons.js](../../App/Core/Ui/assets/runtime/icons.js), [modules/Social/assets/content/runtime.js](../../modules/Social/assets/content/runtime.js) | přes importy / společný runtime |
| [modules/Social/assets/embed/embed-frame.js](../../modules/Social/assets/embed/embed-frame.js) |  | standalone |
| [modules/Social/assets/embed/embed.js](../../modules/Social/assets/embed/embed.js) |  | standalone |
| [modules/Social/assets/moderation/controller.js](../../modules/Social/assets/moderation/controller.js) | [App/Core/Ui/assets/content-updates.js](../../App/Core/Ui/assets/content-updates.js), [App/Core/Ui/assets/runtime/dates.js](../../App/Core/Ui/assets/runtime/dates.js), [App/Core/Ui/assets/runtime/component-renderer.js](../../App/Core/Ui/assets/runtime/component-renderer.js), [App/Core/Ui/assets/component-builders.js](../../App/Core/Ui/assets/component-builders.js), [App/Core/Ui/assets/dialogs.js](../../App/Core/Ui/assets/dialogs.js), [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js) | přes importy / společný runtime |
| [modules/Social/assets/moderation/index.js](../../modules/Social/assets/moderation/index.js) | [App/Core/Ui/assets/runtime/modules.js](../../App/Core/Ui/assets/runtime/modules.js), [modules/Social/assets/moderation/controller.js](../../modules/Social/assets/moderation/controller.js), [App/Core/Ui/assets/list-navigation.js](../../App/Core/Ui/assets/list-navigation.js) | /admin/social/moderation |
| [modules/Social/assets/site/index.js](../../modules/Social/assets/site/index.js) | [App/Core/Ui/assets/runtime/modules.js](../../App/Core/Ui/assets/runtime/modules.js), [App/Core/Ui/assets/analytics.js](../../App/Core/Ui/assets/analytics.js), [modules/Social/assets/site/sidebar-data.js](../../modules/Social/assets/site/sidebar-data.js), [modules/Social/assets/site/sticky-sidebars.js](../../modules/Social/assets/site/sticky-sidebars.js), [modules/Social/assets/site/views.js](../../modules/Social/assets/site/views.js), [modules/Social/assets/site/page-navigation.js](../../modules/Social/assets/site/page-navigation.js), [App/Core/Ui/assets/language-suggestion.js](../../App/Core/Ui/assets/language-suggestion.js) | /, /author, /social, /status, /tag |
| [modules/Social/assets/site/page-navigation.js](../../modules/Social/assets/site/page-navigation.js) | [App/Core/Ui/assets/document-navigation.js](../../App/Core/Ui/assets/document-navigation.js), [App/Core/Ui/assets/runtime/page-navigation.js](../../App/Core/Ui/assets/runtime/page-navigation.js), [App/Core/Ui/assets/runtime/api-client.js](../../App/Core/Ui/assets/runtime/api-client.js), [App/Core/Ui/assets/runtime/component-renderer.js](../../App/Core/Ui/assets/runtime/component-renderer.js), [App/Core/Ui/assets/runtime/lifecycle.js](../../App/Core/Ui/assets/runtime/lifecycle.js), [App/Core/Ui/assets/dialogs.js](../../App/Core/Ui/assets/dialogs.js) | přes importy / společný runtime |
| [modules/Social/assets/site/sidebar-data.js](../../modules/Social/assets/site/sidebar-data.js) | [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js), [App/Core/Ui/assets/runtime/api-client.js](../../App/Core/Ui/assets/runtime/api-client.js), [App/Core/Ui/assets/runtime/lifecycle.js](../../App/Core/Ui/assets/runtime/lifecycle.js), [modules/Social/assets/site/views.js](../../modules/Social/assets/site/views.js) | přes importy / společný runtime |
| [modules/Social/assets/site/sticky-sidebars.js](../../modules/Social/assets/site/sticky-sidebars.js) | [App/Core/Ui/assets/runtime/dom-scope.js](../../App/Core/Ui/assets/runtime/dom-scope.js), [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js), [App/Core/Ui/assets/runtime/lifecycle.js](../../App/Core/Ui/assets/runtime/lifecycle.js) | přes importy / společný runtime |
| [modules/Social/assets/site/views.js](../../modules/Social/assets/site/views.js) | [App/Core/Ui/assets/runtime/component-renderer.js](../../App/Core/Ui/assets/runtime/component-renderer.js) | přes importy / společný runtime |
| [modules/Social/assets/status/comment-pagination.js](../../modules/Social/assets/status/comment-pagination.js) | [App/Core/Ui/assets/page-load.js](../../App/Core/Ui/assets/page-load.js), [modules/Social/assets/status/comments.js](../../modules/Social/assets/status/comments.js) | /, /author, /search/all, /social, /status, /tag |
| [modules/Social/assets/status/comments.js](../../modules/Social/assets/status/comments.js) | [modules/Social/assets/content/comments.js](../../modules/Social/assets/content/comments.js), [modules/Social/assets/status/controller.js](../../modules/Social/assets/status/controller.js) | přes importy / společný runtime |
| [modules/Social/assets/status/controller.js](../../modules/Social/assets/status/controller.js) | [modules/Social/assets/content/comments.js](../../modules/Social/assets/content/comments.js), [modules/Social/assets/content/runtime.js](../../modules/Social/assets/content/runtime.js), [App/Core/Ui/assets/content-updates.js](../../App/Core/Ui/assets/content-updates.js), [App/Core/Ui/assets/runtime/dates.js](../../App/Core/Ui/assets/runtime/dates.js), [App/Core/Ui/assets/runtime/component-renderer.js](../../App/Core/Ui/assets/runtime/component-renderer.js), [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js), [App/Core/Ui/assets/component-builders.js](../../App/Core/Ui/assets/component-builders.js) | přes importy / společný runtime |
| [modules/Social/assets/status/dialog-controller.js](../../modules/Social/assets/status/dialog-controller.js) | [modules/Social/assets/content/comments.js](../../modules/Social/assets/content/comments.js), [modules/Social/assets/content/runtime.js](../../modules/Social/assets/content/runtime.js), [App/Core/Ui/assets/content-updates.js](../../App/Core/Ui/assets/content-updates.js), [App/Core/Ui/assets/runtime/dates.js](../../App/Core/Ui/assets/runtime/dates.js), [App/Core/Ui/assets/runtime/component-renderer.js](../../App/Core/Ui/assets/runtime/component-renderer.js), [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js), [App/Core/Ui/assets/component-builders.js](../../App/Core/Ui/assets/component-builders.js), [modules/Social/assets/status/controller.js](../../modules/Social/assets/status/controller.js), [modules/Social/assets/status/form-actions.js](../../modules/Social/assets/status/form-actions.js) | /, /admin/social/bots, /author, /search/all, /social, /status, /tag |
| [modules/Social/assets/status/feed-loader.js](../../modules/Social/assets/status/feed-loader.js) | [App/Core/Ui/assets/runtime/dom-scope.js](../../App/Core/Ui/assets/runtime/dom-scope.js), [App/Core/Ui/assets/page-load.js](../../App/Core/Ui/assets/page-load.js), [App/Core/Ui/assets/runtime/request-lifecycle.js](../../App/Core/Ui/assets/runtime/request-lifecycle.js), [App/Core/Ui/assets/content-updates.js](../../App/Core/Ui/assets/content-updates.js), [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js), [App/Core/Ui/assets/runtime/api-client.js](../../App/Core/Ui/assets/runtime/api-client.js), [App/Core/Ui/assets/runtime/i18n.js](../../App/Core/Ui/assets/runtime/i18n.js), [App/Core/Ui/assets/runtime/lifecycle.js](../../App/Core/Ui/assets/runtime/lifecycle.js), [App/Core/Ui/assets/runtime/navigation.js](../../App/Core/Ui/assets/runtime/navigation.js), [modules/Social/assets/status/controller.js](../../modules/Social/assets/status/controller.js), [App/Core/Ui/assets/dialogs.js](../../App/Core/Ui/assets/dialogs.js), [App/Core/Ui/assets/component-builders.js](../../App/Core/Ui/assets/component-builders.js), [App/Core/Ui/assets/toasts.js](../../App/Core/Ui/assets/toasts.js) | přes importy / společný runtime |
| [modules/Social/assets/status/form-actions.js](../../modules/Social/assets/status/form-actions.js) | [App/Core/Ui/assets/runtime/dom-scope.js](../../App/Core/Ui/assets/runtime/dom-scope.js), [modules/Social/assets/content/reactions.js](../../modules/Social/assets/content/reactions.js), [App/Core/Ui/assets/content-updates.js](../../App/Core/Ui/assets/content-updates.js), [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js), [App/Core/Ui/assets/runtime/api-client.js](../../App/Core/Ui/assets/runtime/api-client.js), [App/Core/Ui/assets/runtime/i18n.js](../../App/Core/Ui/assets/runtime/i18n.js), [App/Core/Ui/assets/runtime/lifecycle.js](../../App/Core/Ui/assets/runtime/lifecycle.js), [App/Core/Ui/assets/runtime/navigation.js](../../App/Core/Ui/assets/runtime/navigation.js), [modules/Social/assets/status/comments.js](../../modules/Social/assets/status/comments.js), [modules/Social/assets/status/feed-loader.js](../../modules/Social/assets/status/feed-loader.js), [modules/Social/assets/status/form-context.js](../../modules/Social/assets/status/form-context.js), [modules/Social/assets/status/controller.js](../../modules/Social/assets/status/controller.js), [App/Core/Ui/assets/confirm-actions.js](../../App/Core/Ui/assets/confirm-actions.js), [App/Core/Ui/assets/dialogs.js](../../App/Core/Ui/assets/dialogs.js), [App/Core/Ui/assets/form-state.js](../../App/Core/Ui/assets/form-state.js), [App/Core/Ui/assets/form-requests.js](../../App/Core/Ui/assets/form-requests.js), [App/Core/Ui/assets/toasts.js](../../App/Core/Ui/assets/toasts.js) | přes importy / společný runtime |
| [modules/Social/assets/status/form-context.js](../../modules/Social/assets/status/form-context.js) | [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js), [modules/Social/assets/status/controller.js](../../modules/Social/assets/status/controller.js) | přes importy / společný runtime |
| [modules/Social/assets/status/index.js](../../modules/Social/assets/status/index.js) | [App/Core/Ui/assets/list-navigation.js](../../App/Core/Ui/assets/list-navigation.js), [modules/Social/assets/content/index.js](../../modules/Social/assets/content/index.js), [modules/Social/assets/status/media-navigation.js](../../modules/Social/assets/status/media-navigation.js), [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js), [App/Core/Ui/assets/runtime/modules.js](../../App/Core/Ui/assets/runtime/modules.js), [App/Core/Ui/assets/runtime/navigation.js](../../App/Core/Ui/assets/runtime/navigation.js), [modules/Social/assets/status/form-actions.js](../../modules/Social/assets/status/form-actions.js), [modules/Social/assets/status/comments.js](../../modules/Social/assets/status/comments.js), [modules/Social/assets/status/feed-loader.js](../../modules/Social/assets/status/feed-loader.js), [modules/Social/assets/status/form-context.js](../../modules/Social/assets/status/form-context.js), [modules/Social/assets/content/media.js](../../modules/Social/assets/content/media.js), [modules/Social/assets/status/controller.js](../../modules/Social/assets/status/controller.js), [modules/Social/assets/content/translation.js](../../modules/Social/assets/content/translation.js) | /, /admin/social/bots, /author, /search/all, /social, /status, /tag |
| [modules/Social/assets/status/media-navigation.js](../../modules/Social/assets/status/media-navigation.js) | [modules/Social/assets/content/media.js](../../modules/Social/assets/content/media.js), [modules/Social/assets/status/controller.js](../../modules/Social/assets/status/controller.js) | přes importy / společný runtime |
| [modules/Social/assets/users/controller.js](../../modules/Social/assets/users/controller.js) | [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js), [App/Core/Ui/assets/runtime/component-renderer.js](../../App/Core/Ui/assets/runtime/component-renderer.js), [App/Core/Ui/assets/component-builders.js](../../App/Core/Ui/assets/component-builders.js) | přes importy / společný runtime |
| [modules/Social/assets/users/following.js](../../modules/Social/assets/users/following.js) | [App/Core/Ui/assets/page-load.js](../../App/Core/Ui/assets/page-load.js), [App/Core/Ui/assets/runtime/dom.js](../../App/Core/Ui/assets/runtime/dom.js), [App/Core/Ui/assets/runtime/api-client.js](../../App/Core/Ui/assets/runtime/api-client.js), [App/Core/Ui/assets/runtime/request-lifecycle.js](../../App/Core/Ui/assets/runtime/request-lifecycle.js), [App/Core/Ui/assets/runtime/i18n.js](../../App/Core/Ui/assets/runtime/i18n.js), [modules/Social/assets/users/controller.js](../../modules/Social/assets/users/controller.js), [App/Core/Ui/assets/component-builders.js](../../App/Core/Ui/assets/component-builders.js), [App/Core/Ui/assets/form-requests.js](../../App/Core/Ui/assets/form-requests.js), [App/Core/Ui/assets/toasts.js](../../App/Core/Ui/assets/toasts.js) | přes importy / společný runtime |
| [modules/Social/assets/users/index.js](../../modules/Social/assets/users/index.js) | [App/Core/Identity/assets/index.js](../../App/Core/Identity/assets/index.js), [modules/Social/assets/users/controller.js](../../modules/Social/assets/users/controller.js) | přes importy / společný runtime |
| [modules/Social/assets/users/public.js](../../modules/Social/assets/users/public.js) | [modules/Social/assets/users/index.js](../../modules/Social/assets/users/index.js), [modules/Social/assets/users/following.js](../../modules/Social/assets/users/following.js) | /, /author, /social, /status, /tag |

## PHP partialy


## PHP renderery

- [App/Core/Identity/Views.php](../../App/Core/Identity/Views.php): `accountEditorId`, `accountEditorUrl`, `statusLabels`, `userMenu`, `adminFormFields`, `avatar`
- [App/Core/Notifications/Views.php](../../App/Core/Notifications/Views.php): `menu`, `items`
- [App/Core/Ui/Admin/Views.php](../../App/Core/Ui/Admin/Views.php): `listCard`, `modalAction`, `admin_filter_text`, `admin_per_page`, `admin_page`, `admin_list_query`, `admin_list_url`, `admin_pagination_view_data`, `paginationMeta`, `sortState`, `sortOrder`, `sortHeadings`
- [App/Core/Updates/Views.php](../../App/Core/Updates/Views.php): `model`

## Všechny PHP šablony

- [App/Core/Ui/Admin/templates/shell.php](../../App/Core/Ui/Admin/templates/shell.php)
- [App/Core/Ui/templates/access-shell.php](../../App/Core/Ui/templates/access-shell.php)
- [App/Core/Ui/templates/document.php](../../App/Core/Ui/templates/document.php)
- [App/Core/Ui/templates/error.php](../../App/Core/Ui/templates/error.php)
- [App/Core/Ui/templates/errorFallback.php](../../App/Core/Ui/templates/errorFallback.php)
- [App/Core/Ui/templates/head.php](../../App/Core/Ui/templates/head.php)
- [App/Core/Ui/templates/public-footer.php](../../App/Core/Ui/templates/public-footer.php)
- [App/Core/Ui/templates/public-shell.php](../../App/Core/Ui/templates/public-shell.php)
- [modules/Social/templates/status/embed.php](../../modules/Social/templates/status/embed.php)

## CSS mimo hlavní importní graf

- [modules/Social/assets/embed/embed.css](../../modules/Social/assets/embed/embed.css): `embed-card`, `share-code`, `share-heading`, `share-page`

## Vlastnictví a načítání CSS v pořadí kaskády

| Soubor | Manifest | Trasy |
| --- | --- | --- |
| [App/Core/Identity/assets/styles/authentication.css](../../App/Core/Identity/assets/styles/authentication.css) | [App/Core/Identity/assets/module.json](../../App/Core/Identity/assets/module.json) | /login, /register, /recovery |
| [App/Core/Identity/assets/styles/avatar-upload.css](../../App/Core/Identity/assets/styles/avatar-upload.css) | [App/Core/Identity/assets/module.json](../../App/Core/Identity/assets/module.json) | public, admin, /account |
| [App/Core/Identity/assets/styles/user-menu.css](../../App/Core/Identity/assets/styles/user-menu.css) | [App/Core/Identity/assets/module.json](../../App/Core/Identity/assets/module.json) | public, admin, /account |
| [App/Core/Notifications/assets/styles/notification-items.css](../../App/Core/Notifications/assets/styles/notification-items.css) | [App/Core/Notifications/assets/module.json](../../App/Core/Notifications/assets/module.json) | public, admin, /notifications, /access/notifications |
| [App/Core/Notifications/assets/styles/notification-nav.css](../../App/Core/Notifications/assets/styles/notification-nav.css) | [App/Core/Notifications/assets/module.json](../../App/Core/Notifications/assets/module.json) | public, admin, /notifications, /access/notifications |
| [App/Core/Notifications/assets/styles/notification-preview.css](../../App/Core/Notifications/assets/styles/notification-preview.css) | [App/Core/Notifications/assets/module.json](../../App/Core/Notifications/assets/module.json) | public, admin, /notifications, /access/notifications |
| [App/Core/Security/assets/styles/captcha.css](../../App/Core/Security/assets/styles/captcha.css) | [App/Core/Security/assets/module.json](../../App/Core/Security/assets/module.json) | public |
| [App/Core/Ui/assets/admin/styles/admin-content-mobile.css](../../App/Core/Ui/assets/admin/styles/admin-content-mobile.css) | [App/Core/Ui/assets/admin/module.json](../../App/Core/Ui/assets/admin/module.json) | admin |
| [App/Core/Ui/assets/admin/styles/admin-lists-desktop.css](../../App/Core/Ui/assets/admin/styles/admin-lists-desktop.css) | [App/Core/Ui/assets/admin/module.json](../../App/Core/Ui/assets/admin/module.json) | admin |
| [App/Core/Ui/assets/admin/styles/admin-lists.css](../../App/Core/Ui/assets/admin/styles/admin-lists.css) | [App/Core/Ui/assets/admin/module.json](../../App/Core/Ui/assets/admin/module.json) | admin |
| [App/Core/Ui/assets/admin/styles/admin-navigation-and-content.css](../../App/Core/Ui/assets/admin/styles/admin-navigation-and-content.css) | [App/Core/Ui/assets/admin/module.json](../../App/Core/Ui/assets/admin/module.json) | admin |
| [App/Core/Ui/assets/admin/styles/admin-shell-desktop.css](../../App/Core/Ui/assets/admin/styles/admin-shell-desktop.css) | [App/Core/Ui/assets/admin/module.json](../../App/Core/Ui/assets/admin/module.json) | admin |
| [App/Core/Ui/assets/admin/styles/admin-shell.css](../../App/Core/Ui/assets/admin/styles/admin-shell.css) | [App/Core/Ui/assets/admin/module.json](../../App/Core/Ui/assets/admin/module.json) | admin |
| [App/Core/Ui/assets/styles/alerts.css](../../App/Core/Ui/assets/styles/alerts.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | * |
| [App/Core/Ui/assets/styles/avatar-sizes.css](../../App/Core/Ui/assets/styles/avatar-sizes.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | * |
| [App/Core/Ui/assets/styles/avatar.css](../../App/Core/Ui/assets/styles/avatar.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | * |
| [App/Core/Ui/assets/styles/badges.css](../../App/Core/Ui/assets/styles/badges.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | * |
| [App/Core/Ui/assets/styles/brand-logo.css](../../App/Core/Ui/assets/styles/brand-logo.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | * |
| [App/Core/Ui/assets/styles/buttons.css](../../App/Core/Ui/assets/styles/buttons.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | * |
| [App/Core/Ui/assets/styles/cards-mobile.css](../../App/Core/Ui/assets/styles/cards-mobile.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | * |
| [App/Core/Ui/assets/styles/cards.css](../../App/Core/Ui/assets/styles/cards.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | * |
| [App/Core/Ui/assets/styles/check-card.css](../../App/Core/Ui/assets/styles/check-card.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | * |
| [App/Core/Ui/assets/styles/check-line.css](../../App/Core/Ui/assets/styles/check-line.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | * |
| [App/Core/Ui/assets/styles/code-block.css](../../App/Core/Ui/assets/styles/code-block.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | * |
| [App/Core/Ui/assets/styles/containers-mobile.css](../../App/Core/Ui/assets/styles/containers-mobile.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | * |
| [App/Core/Ui/assets/styles/content-images-contain.css](../../App/Core/Ui/assets/styles/content-images-contain.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | * |
| [App/Core/Ui/assets/styles/content-images.css](../../App/Core/Ui/assets/styles/content-images.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | * |
| [App/Core/Ui/assets/styles/context-menu-actions.css](../../App/Core/Ui/assets/styles/context-menu-actions.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | * |
| [App/Core/Ui/assets/styles/context-menu-trigger.css](../../App/Core/Ui/assets/styles/context-menu-trigger.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | * |
| [App/Core/Ui/assets/styles/cookie-consent-mobile.css](../../App/Core/Ui/assets/styles/cookie-consent-mobile.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | public, /search/all |
| [App/Core/Ui/assets/styles/cookie-consent.css](../../App/Core/Ui/assets/styles/cookie-consent.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | public, /search/all |
| [App/Core/Ui/assets/styles/dashboard.css](../../App/Core/Ui/assets/styles/dashboard.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | /admin |
| [App/Core/Ui/assets/styles/disclosure.css](../../App/Core/Ui/assets/styles/disclosure.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | * |
| [App/Core/Ui/assets/styles/empty-state.css](../../App/Core/Ui/assets/styles/empty-state.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | * |
| [App/Core/Ui/assets/styles/field-inline-desktop.css](../../App/Core/Ui/assets/styles/field-inline-desktop.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | * |
| [App/Core/Ui/assets/styles/field-inline.css](../../App/Core/Ui/assets/styles/field-inline.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | * |
| [App/Core/Ui/assets/styles/fields.css](../../App/Core/Ui/assets/styles/fields.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | * |
| [App/Core/Ui/assets/styles/filter-chips.css](../../App/Core/Ui/assets/styles/filter-chips.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | admin |
| [App/Core/Ui/assets/styles/filter-menu.css](../../App/Core/Ui/assets/styles/filter-menu.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | * |
| [App/Core/Ui/assets/styles/global-search-controls.css](../../App/Core/Ui/assets/styles/global-search-controls.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | public, /search/all |
| [App/Core/Ui/assets/styles/global-search-mobile.css](../../App/Core/Ui/assets/styles/global-search-mobile.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | public, /search/all |
| [App/Core/Ui/assets/styles/global-search.css](../../App/Core/Ui/assets/styles/global-search.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | public, /search/all |
| [App/Core/Ui/assets/styles/grid-desktop.css](../../App/Core/Ui/assets/styles/grid-desktop.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | * |
| [App/Core/Ui/assets/styles/identity-rows.css](../../App/Core/Ui/assets/styles/identity-rows.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | public, admin |
| [App/Core/Ui/assets/styles/input-icon.css](../../App/Core/Ui/assets/styles/input-icon.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | * |
| [App/Core/Ui/assets/styles/language.css](../../App/Core/Ui/assets/styles/language.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | public, /search/all |
| [App/Core/Ui/assets/styles/layout.css](../../App/Core/Ui/assets/styles/layout.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | * |
| [App/Core/Ui/assets/styles/load-more.css](../../App/Core/Ui/assets/styles/load-more.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | public, admin |
| [App/Core/Ui/assets/styles/loading.css](../../App/Core/Ui/assets/styles/loading.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | * |
| [App/Core/Ui/assets/styles/mobile-inputs-and-dialogs.css](../../App/Core/Ui/assets/styles/mobile-inputs-and-dialogs.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | * |
| [App/Core/Ui/assets/styles/modal-confirm-buttons.css](../../App/Core/Ui/assets/styles/modal-confirm-buttons.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | * |
| [App/Core/Ui/assets/styles/modal-layout.css](../../App/Core/Ui/assets/styles/modal-layout.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | * |
| [App/Core/Ui/assets/styles/modal-workspace-desktop.css](../../App/Core/Ui/assets/styles/modal-workspace-desktop.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | * |
| [App/Core/Ui/assets/styles/modal.css](../../App/Core/Ui/assets/styles/modal.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | * |
| [App/Core/Ui/assets/styles/nav-badge.css](../../App/Core/Ui/assets/styles/nav-badge.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) |  |
| [App/Core/Ui/assets/styles/navbar-mobile.css](../../App/Core/Ui/assets/styles/navbar-mobile.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | public, /search/all |
| [App/Core/Ui/assets/styles/navbar.css](../../App/Core/Ui/assets/styles/navbar.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | public, admin, /install |
| [App/Core/Ui/assets/styles/pagination-desktop.css](../../App/Core/Ui/assets/styles/pagination-desktop.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | admin |
| [App/Core/Ui/assets/styles/pagination.css](../../App/Core/Ui/assets/styles/pagination.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | admin |
| [App/Core/Ui/assets/styles/popovers.css](../../App/Core/Ui/assets/styles/popovers.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | * |
| [App/Core/Ui/assets/styles/public-workspace.css](../../App/Core/Ui/assets/styles/public-workspace.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | public, admin |
| [App/Core/Ui/assets/styles/reduced-motion.css](../../App/Core/Ui/assets/styles/reduced-motion.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | * |
| [App/Core/Ui/assets/styles/reset.css](../../App/Core/Ui/assets/styles/reset.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | * |
| [App/Core/Ui/assets/styles/resource-text.css](../../App/Core/Ui/assets/styles/resource-text.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | * |
| [App/Core/Ui/assets/styles/result-list.css](../../App/Core/Ui/assets/styles/result-list.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | public, admin, /install |
| [App/Core/Ui/assets/styles/section-desktop.css](../../App/Core/Ui/assets/styles/section-desktop.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | * |
| [App/Core/Ui/assets/styles/split-desktop.css](../../App/Core/Ui/assets/styles/split-desktop.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | * |
| [App/Core/Ui/assets/styles/status-indicator-warning.css](../../App/Core/Ui/assets/styles/status-indicator-warning.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | * |
| [App/Core/Ui/assets/styles/status-indicators.css](../../App/Core/Ui/assets/styles/status-indicators.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | * |
| [App/Core/Ui/assets/styles/switcher.css](../../App/Core/Ui/assets/styles/switcher.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) |  |
| [App/Core/Ui/assets/styles/table-identity.css](../../App/Core/Ui/assets/styles/table-identity.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | public, admin |
| [App/Core/Ui/assets/styles/tables-mobile.css](../../App/Core/Ui/assets/styles/tables-mobile.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | admin, /install |
| [App/Core/Ui/assets/styles/tables.css](../../App/Core/Ui/assets/styles/tables.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | admin, /install |
| [App/Core/Ui/assets/styles/tabs.css](../../App/Core/Ui/assets/styles/tabs.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | public, admin |
| [App/Core/Ui/assets/styles/toasts.css](../../App/Core/Ui/assets/styles/toasts.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | * |
| [App/Core/Ui/assets/styles/tokens.css](../../App/Core/Ui/assets/styles/tokens.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | * |
| [App/Core/Ui/assets/styles/tooltip.css](../../App/Core/Ui/assets/styles/tooltip.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | * |
| [App/Core/Ui/assets/styles/visibility.css](../../App/Core/Ui/assets/styles/visibility.css) | [App/Core/Ui/assets/module.json](../../App/Core/Ui/assets/module.json) | * |
| [modules/Social/assets/content/styles/discussion-content.css](../../modules/Social/assets/content/styles/discussion-content.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) |  |
| [modules/Social/assets/content/styles/discussion-editing.css](../../modules/Social/assets/content/styles/discussion-editing.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) |  |
| [modules/Social/assets/content/styles/discussion-mobile.css](../../modules/Social/assets/content/styles/discussion-mobile.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) |  |
| [modules/Social/assets/content/styles/hashtags.css](../../modules/Social/assets/content/styles/hashtags.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) |  |
| [modules/Social/assets/content/styles/mobile.css](../../modules/Social/assets/content/styles/mobile.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) |  |
| [modules/Social/assets/content/styles/mobile.css](../../modules/Social/assets/content/styles/mobile.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) |  |
| [modules/Social/assets/content/styles/mobile.css](../../modules/Social/assets/content/styles/mobile.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) |  |
| [modules/Social/assets/content/styles/status-content.css](../../modules/Social/assets/content/styles/status-content.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) |  |
| [modules/Social/assets/content/styles/status-content.css](../../modules/Social/assets/content/styles/status-content.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) |  |
| [modules/Social/assets/content/styles/status-editing.css](../../modules/Social/assets/content/styles/status-editing.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) |  |
| [modules/Social/assets/content/styles/status-text.css](../../modules/Social/assets/content/styles/status-text.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) |  |
| [modules/Social/assets/site/styles/home-feed-toolbar.css](../../modules/Social/assets/site/styles/home-feed-toolbar.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /, /social, /status, /author, /tag |
| [modules/Social/assets/site/styles/public-content-meta.css](../../modules/Social/assets/site/styles/public-content-meta.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /, /social, /status, /author, /tag |
| [modules/Social/assets/site/styles/public-layout-desktop.css](../../modules/Social/assets/site/styles/public-layout-desktop.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /, /social, /status, /author, /tag |
| [modules/Social/assets/site/styles/public-layout.css](../../modules/Social/assets/site/styles/public-layout.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /, /social, /status, /author, /tag |
| [modules/Social/assets/site/styles/public-list-header-inset-mobile.css](../../modules/Social/assets/site/styles/public-list-header-inset-mobile.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /, /social, /status, /author, /tag |
| [modules/Social/assets/site/styles/public-list-header-mobile.css](../../modules/Social/assets/site/styles/public-list-header-mobile.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /, /social, /status, /author, /tag |
| [modules/Social/assets/site/styles/public-list-header.css](../../modules/Social/assets/site/styles/public-list-header.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /, /social, /status, /author, /tag |
| [modules/Social/assets/site/styles/public-sidebar-footer.css](../../modules/Social/assets/site/styles/public-sidebar-footer.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /, /social, /status, /author, /tag |
| [modules/Social/assets/site/styles/public-sidebar.css](../../modules/Social/assets/site/styles/public-sidebar.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /, /social, /status, /author, /tag |
| [modules/Social/assets/site/styles/sidebar-lists.css](../../modules/Social/assets/site/styles/sidebar-lists.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /, /social, /status, /author, /tag |
| [modules/Social/assets/site/styles/sidebar-sticky.css](../../modules/Social/assets/site/styles/sidebar-sticky.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /, /social, /status, /author, /tag |
| [modules/Social/assets/status/styles/author-meta.css](../../modules/Social/assets/status/styles/author-meta.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /, /social, /status, /author, /tag, /search/all |
| [modules/Social/assets/status/styles/author-meta.css](../../modules/Social/assets/status/styles/author-meta.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /admin/social/moderation |
| [modules/Social/assets/status/styles/comment-menu.css](../../modules/Social/assets/status/styles/comment-menu.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /, /social, /status, /author, /tag, /search/all |
| [modules/Social/assets/status/styles/comment-menu.css](../../modules/Social/assets/status/styles/comment-menu.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /admin/social/moderation |
| [modules/Social/assets/status/styles/composer-loading.css](../../modules/Social/assets/status/styles/composer-loading.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /, /social, /status, /author, /tag, /search/all |
| [modules/Social/assets/status/styles/embed-preview.css](../../modules/Social/assets/status/styles/embed-preview.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /, /social, /status, /author, /tag, /search/all |
| [modules/Social/assets/status/styles/feedback-mobile.css](../../modules/Social/assets/status/styles/feedback-mobile.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /, /social, /status, /author, /tag, /search/all |
| [modules/Social/assets/status/styles/home-feed-mobile.css](../../modules/Social/assets/status/styles/home-feed-mobile.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /, /social, /status, /author, /tag, /search/all |
| [modules/Social/assets/status/styles/home-feed-switch-mobile.css](../../modules/Social/assets/status/styles/home-feed-switch-mobile.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /, /social, /status, /author, /tag, /search/all |
| [modules/Social/assets/status/styles/home-feed.css](../../modules/Social/assets/status/styles/home-feed.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /, /social, /status, /author, /tag, /search/all |
| [modules/Social/assets/status/styles/status-avatars.css](../../modules/Social/assets/status/styles/status-avatars.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /, /social, /status, /author, /tag, /search/all |
| [modules/Social/assets/status/styles/status-avatars.css](../../modules/Social/assets/status/styles/status-avatars.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /admin/social/moderation |
| [modules/Social/assets/status/styles/status-content-mobile.css](../../modules/Social/assets/status/styles/status-content-mobile.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /, /social, /status, /author, /tag, /search/all |
| [modules/Social/assets/status/styles/status-content-mobile.css](../../modules/Social/assets/status/styles/status-content-mobile.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /admin/social/moderation |
| [modules/Social/assets/status/styles/status-detail.css](../../modules/Social/assets/status/styles/status-detail.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /, /social, /status, /author, /tag, /search/all |
| [modules/Social/assets/status/styles/status-detail.css](../../modules/Social/assets/status/styles/status-detail.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /admin/social/moderation |
| [modules/Social/assets/status/styles/status-editing.css](../../modules/Social/assets/status/styles/status-editing.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /, /social, /status, /author, /tag, /search/all |
| [modules/Social/assets/status/styles/status-editing.css](../../modules/Social/assets/status/styles/status-editing.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /admin/social/bots |
| [modules/Social/assets/status/styles/status-editing.css](../../modules/Social/assets/status/styles/status-editing.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /admin/social/moderation |
| [modules/Social/assets/status/styles/status-feed-mobile.css](../../modules/Social/assets/status/styles/status-feed-mobile.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /, /social, /status, /author, /tag, /search/all |
| [modules/Social/assets/status/styles/status-feed.css](../../modules/Social/assets/status/styles/status-feed.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /, /social, /status, /author, /tag, /search/all |
| [modules/Social/assets/status/styles/status-header.css](../../modules/Social/assets/status/styles/status-header.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /, /social, /status, /author, /tag, /search/all |
| [modules/Social/assets/status/styles/status-header.css](../../modules/Social/assets/status/styles/status-header.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /admin/social/moderation |
| [modules/Social/assets/status/styles/status-inline-link.css](../../modules/Social/assets/status/styles/status-inline-link.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /, /social, /status, /author, /tag, /search/all |
| [modules/Social/assets/status/styles/status-inline-link.css](../../modules/Social/assets/status/styles/status-inline-link.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /admin/social/moderation |
| [modules/Social/assets/status/styles/status-menu.css](../../modules/Social/assets/status/styles/status-menu.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /, /social, /status, /author, /tag, /search/all |
| [modules/Social/assets/status/styles/status-menu.css](../../modules/Social/assets/status/styles/status-menu.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /admin/social/moderation |
| [modules/Social/assets/status/styles/status-text.css](../../modules/Social/assets/status/styles/status-text.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /, /social, /status, /author, /tag, /search/all |
| [modules/Social/assets/status/styles/status-text.css](../../modules/Social/assets/status/styles/status-text.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /admin/social/moderation |
| [modules/Social/assets/users/styles/following-mobile.css](../../modules/Social/assets/users/styles/following-mobile.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /, /social, /status, /author, /tag |
| [modules/Social/assets/users/styles/profile-avatar.css](../../modules/Social/assets/users/styles/profile-avatar.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /, /social, /status, /author, /tag |
| [modules/Social/assets/users/styles/profile-details.css](../../modules/Social/assets/users/styles/profile-details.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /, /social, /status, /author, /tag |
| [modules/Social/assets/users/styles/profile-layout-desktop.css](../../modules/Social/assets/users/styles/profile-layout-desktop.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /, /social, /status, /author, /tag |
| [modules/Social/assets/users/styles/profile-main-desktop.css](../../modules/Social/assets/users/styles/profile-main-desktop.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /, /social, /status, /author, /tag |
| [modules/Social/assets/users/styles/profile.css](../../modules/Social/assets/users/styles/profile.css) | [modules/Social/assets/module.json](../../modules/Social/assets/module.json) | /, /social, /status, /author, /tag |

## CSS třídy

Všechny třídy ze stylů deklarovaných manifesty vlastníků. Počet souborů není počet duplicit; zahrnuje stavy a breakpointy.

| Třída | Soubory |
| --- | --- |
| `admin-backdrop` | [App/Core/Ui/assets/admin/styles/admin-shell-desktop.css](../../App/Core/Ui/assets/admin/styles/admin-shell-desktop.css), [App/Core/Ui/assets/admin/styles/admin-shell.css](../../App/Core/Ui/assets/admin/styles/admin-shell.css) |
| `admin-brand` | [App/Core/Ui/assets/admin/styles/admin-navigation-and-content.css](../../App/Core/Ui/assets/admin/styles/admin-navigation-and-content.css), [App/Core/Ui/assets/admin/styles/admin-shell.css](../../App/Core/Ui/assets/admin/styles/admin-shell.css) |
| `admin-content` | [App/Core/Ui/assets/admin/styles/admin-navigation-and-content.css](../../App/Core/Ui/assets/admin/styles/admin-navigation-and-content.css), [App/Core/Ui/assets/admin/styles/admin-shell-desktop.css](../../App/Core/Ui/assets/admin/styles/admin-shell-desktop.css), [App/Core/Ui/assets/styles/containers-mobile.css](../../App/Core/Ui/assets/styles/containers-mobile.css) |
| `admin-filter-actions` | [App/Core/Ui/assets/admin/styles/admin-content-mobile.css](../../App/Core/Ui/assets/admin/styles/admin-content-mobile.css), [App/Core/Ui/assets/admin/styles/admin-lists-desktop.css](../../App/Core/Ui/assets/admin/styles/admin-lists-desktop.css), [App/Core/Ui/assets/admin/styles/admin-lists.css](../../App/Core/Ui/assets/admin/styles/admin-lists.css) |
| `admin-list-toolbar` | [App/Core/Ui/assets/admin/styles/admin-lists-desktop.css](../../App/Core/Ui/assets/admin/styles/admin-lists-desktop.css), [App/Core/Ui/assets/admin/styles/admin-lists.css](../../App/Core/Ui/assets/admin/styles/admin-lists.css), [App/Core/Ui/assets/admin/styles/admin-shell-desktop.css](../../App/Core/Ui/assets/admin/styles/admin-shell-desktop.css) |
| `admin-main` | [App/Core/Ui/assets/admin/styles/admin-navigation-and-content.css](../../App/Core/Ui/assets/admin/styles/admin-navigation-and-content.css), [App/Core/Ui/assets/admin/styles/admin-shell-desktop.css](../../App/Core/Ui/assets/admin/styles/admin-shell-desktop.css) |
| `admin-menu-btn` | [App/Core/Ui/assets/admin/styles/admin-shell-desktop.css](../../App/Core/Ui/assets/admin/styles/admin-shell-desktop.css) |
| `admin-nav` | [App/Core/Ui/assets/admin/styles/admin-navigation-and-content.css](../../App/Core/Ui/assets/admin/styles/admin-navigation-and-content.css) |
| `admin-nav-chevron` | [App/Core/Ui/assets/admin/styles/admin-navigation-and-content.css](../../App/Core/Ui/assets/admin/styles/admin-navigation-and-content.css) |
| `admin-nav-group` | [App/Core/Ui/assets/admin/styles/admin-navigation-and-content.css](../../App/Core/Ui/assets/admin/styles/admin-navigation-and-content.css) |
| `admin-nav-link` | [App/Core/Ui/assets/admin/styles/admin-navigation-and-content.css](../../App/Core/Ui/assets/admin/styles/admin-navigation-and-content.css), [App/Core/Ui/assets/admin/styles/admin-shell-desktop.css](../../App/Core/Ui/assets/admin/styles/admin-shell-desktop.css) |
| `admin-nav-open` | [App/Core/Ui/assets/admin/styles/admin-shell-desktop.css](../../App/Core/Ui/assets/admin/styles/admin-shell-desktop.css), [App/Core/Ui/assets/admin/styles/admin-shell.css](../../App/Core/Ui/assets/admin/styles/admin-shell.css) |
| `admin-nav-submenu` | [App/Core/Ui/assets/admin/styles/admin-navigation-and-content.css](../../App/Core/Ui/assets/admin/styles/admin-navigation-and-content.css) |
| `admin-nav-summary` | [App/Core/Ui/assets/admin/styles/admin-navigation-and-content.css](../../App/Core/Ui/assets/admin/styles/admin-navigation-and-content.css) |
| `admin-per-page-form` | [App/Core/Ui/assets/admin/styles/admin-lists-desktop.css](../../App/Core/Ui/assets/admin/styles/admin-lists-desktop.css), [App/Core/Ui/assets/admin/styles/admin-lists.css](../../App/Core/Ui/assets/admin/styles/admin-lists.css) |
| `admin-search-form` | [App/Core/Ui/assets/admin/styles/admin-lists-desktop.css](../../App/Core/Ui/assets/admin/styles/admin-lists-desktop.css), [App/Core/Ui/assets/admin/styles/admin-lists.css](../../App/Core/Ui/assets/admin/styles/admin-lists.css) |
| `admin-shell` | [App/Core/Ui/assets/admin/styles/admin-shell-desktop.css](../../App/Core/Ui/assets/admin/styles/admin-shell-desktop.css), [App/Core/Ui/assets/admin/styles/admin-shell.css](../../App/Core/Ui/assets/admin/styles/admin-shell.css) |
| `admin-shell-page` | [App/Core/Ui/assets/admin/styles/admin-shell.css](../../App/Core/Ui/assets/admin/styles/admin-shell.css) |
| `admin-sidebar` | [App/Core/Ui/assets/admin/styles/admin-shell-desktop.css](../../App/Core/Ui/assets/admin/styles/admin-shell-desktop.css), [App/Core/Ui/assets/admin/styles/admin-shell.css](../../App/Core/Ui/assets/admin/styles/admin-shell.css) |
| `admin-sidebar-close` | [App/Core/Ui/assets/admin/styles/admin-shell-desktop.css](../../App/Core/Ui/assets/admin/styles/admin-shell-desktop.css) |
| `admin-sidebar-footer` | [App/Core/Ui/assets/admin/styles/admin-navigation-and-content.css](../../App/Core/Ui/assets/admin/styles/admin-navigation-and-content.css) |
| `admin-sidebar-header` | [App/Core/Ui/assets/admin/styles/admin-shell.css](../../App/Core/Ui/assets/admin/styles/admin-shell.css) |
| `admin-sidebar-tools` | [App/Core/Ui/assets/admin/styles/admin-shell.css](../../App/Core/Ui/assets/admin/styles/admin-shell.css) |
| `admin-topbar` | [App/Core/Ui/assets/admin/styles/admin-navigation-and-content.css](../../App/Core/Ui/assets/admin/styles/admin-navigation-and-content.css), [App/Core/Ui/assets/admin/styles/admin-shell-desktop.css](../../App/Core/Ui/assets/admin/styles/admin-shell-desktop.css) |
| `admin-topbar-actions` | [App/Core/Ui/assets/admin/styles/admin-navigation-and-content.css](../../App/Core/Ui/assets/admin/styles/admin-navigation-and-content.css) |
| `admin-topbar-title` | [App/Core/Ui/assets/admin/styles/admin-navigation-and-content.css](../../App/Core/Ui/assets/admin/styles/admin-navigation-and-content.css) |
| `admin-user` | [App/Core/Ui/assets/admin/styles/admin-navigation-and-content.css](../../App/Core/Ui/assets/admin/styles/admin-navigation-and-content.css) |
| `alert` | [App/Core/Ui/assets/styles/alerts.css](../../App/Core/Ui/assets/styles/alerts.css), [modules/Social/assets/status/styles/feedback-mobile.css](../../modules/Social/assets/status/styles/feedback-mobile.css), [modules/Social/assets/status/styles/home-feed-switch-mobile.css](../../modules/Social/assets/status/styles/home-feed-switch-mobile.css) |
| `alert-danger` | [App/Core/Ui/assets/styles/alerts.css](../../App/Core/Ui/assets/styles/alerts.css) |
| `alert-info` | [App/Core/Ui/assets/styles/alerts.css](../../App/Core/Ui/assets/styles/alerts.css) |
| `alert-success` | [App/Core/Ui/assets/styles/alerts.css](../../App/Core/Ui/assets/styles/alerts.css) |
| `alert-warning` | [App/Core/Ui/assets/styles/alerts.css](../../App/Core/Ui/assets/styles/alerts.css) |
| `archive-actions` | [modules/Social/assets/site/styles/public-list-header.css](../../modules/Social/assets/site/styles/public-list-header.css) |
| `archive-filter` | [modules/Social/assets/site/styles/home-feed-toolbar.css](../../modules/Social/assets/site/styles/home-feed-toolbar.css), [modules/Social/assets/site/styles/public-list-header.css](../../modules/Social/assets/site/styles/public-list-header.css) |
| `auth-page` | [App/Core/Identity/assets/styles/authentication.css](../../App/Core/Identity/assets/styles/authentication.css) |
| `avatar` | [App/Core/Ui/assets/styles/avatar-sizes.css](../../App/Core/Ui/assets/styles/avatar-sizes.css), [App/Core/Ui/assets/styles/avatar.css](../../App/Core/Ui/assets/styles/avatar.css), [App/Core/Ui/assets/styles/identity-rows.css](../../App/Core/Ui/assets/styles/identity-rows.css), [modules/Social/assets/status/styles/status-avatars.css](../../modules/Social/assets/status/styles/status-avatars.css), [modules/Social/assets/users/styles/profile.css](../../modules/Social/assets/users/styles/profile.css) |
| `avatar-editor` | [App/Core/Identity/assets/styles/avatar-upload.css](../../App/Core/Identity/assets/styles/avatar-upload.css) |
| `avatar-editor-controls` | [App/Core/Identity/assets/styles/avatar-upload.css](../../App/Core/Identity/assets/styles/avatar-upload.css) |
| `avatar-editor-remove` | [App/Core/Identity/assets/styles/avatar-upload.css](../../App/Core/Identity/assets/styles/avatar-upload.css) |
| `avatar-fallback` | [App/Core/Ui/assets/styles/avatar.css](../../App/Core/Ui/assets/styles/avatar.css) |
| `avatar-sm` | [App/Core/Ui/assets/styles/avatar-sizes.css](../../App/Core/Ui/assets/styles/avatar-sizes.css) |
| `avatar-upload` | [App/Core/Identity/assets/styles/avatar-upload.css](../../App/Core/Identity/assets/styles/avatar-upload.css) |
| `avatar-upload-drop` | [App/Core/Identity/assets/styles/avatar-upload.css](../../App/Core/Identity/assets/styles/avatar-upload.css) |
| `avatar-upload-empty` | [App/Core/Identity/assets/styles/avatar-upload.css](../../App/Core/Identity/assets/styles/avatar-upload.css) |
| `avatar-upload-empty-note` | [App/Core/Identity/assets/styles/avatar-upload.css](../../App/Core/Identity/assets/styles/avatar-upload.css) |
| `avatar-upload-preview` | [App/Core/Identity/assets/styles/avatar-upload.css](../../App/Core/Identity/assets/styles/avatar-upload.css) |
| `avatar-xl` | [App/Core/Ui/assets/styles/avatar-sizes.css](../../App/Core/Ui/assets/styles/avatar-sizes.css) |
| `badge` | [App/Core/Ui/assets/admin/styles/admin-lists.css](../../App/Core/Ui/assets/admin/styles/admin-lists.css), [App/Core/Ui/assets/styles/badges.css](../../App/Core/Ui/assets/styles/badges.css), [App/Core/Ui/assets/styles/dashboard.css](../../App/Core/Ui/assets/styles/dashboard.css), [App/Core/Ui/assets/styles/filter-chips.css](../../App/Core/Ui/assets/styles/filter-chips.css), [App/Core/Ui/assets/styles/reset.css](../../App/Core/Ui/assets/styles/reset.css), [App/Core/Ui/assets/styles/tables.css](../../App/Core/Ui/assets/styles/tables.css) |
| `badge-danger` | [App/Core/Ui/assets/styles/alerts.css](../../App/Core/Ui/assets/styles/alerts.css), [App/Core/Ui/assets/styles/badges.css](../../App/Core/Ui/assets/styles/badges.css) |
| `badge-info` | [App/Core/Ui/assets/styles/alerts.css](../../App/Core/Ui/assets/styles/alerts.css), [App/Core/Ui/assets/styles/badges.css](../../App/Core/Ui/assets/styles/badges.css) |
| `badge-success` | [App/Core/Ui/assets/styles/alerts.css](../../App/Core/Ui/assets/styles/alerts.css), [App/Core/Ui/assets/styles/badges.css](../../App/Core/Ui/assets/styles/badges.css) |
| `badge-warning` | [App/Core/Ui/assets/styles/alerts.css](../../App/Core/Ui/assets/styles/alerts.css), [App/Core/Ui/assets/styles/badges.css](../../App/Core/Ui/assets/styles/badges.css) |
| `block` | [App/Core/Ui/assets/styles/buttons.css](../../App/Core/Ui/assets/styles/buttons.css) |
| `brand-logo` | [App/Core/Ui/assets/admin/styles/admin-shell.css](../../App/Core/Ui/assets/admin/styles/admin-shell.css), [App/Core/Ui/assets/styles/brand-logo.css](../../App/Core/Ui/assets/styles/brand-logo.css) |
| `btn` | [App/Core/Identity/assets/styles/authentication.css](../../App/Core/Identity/assets/styles/authentication.css), [App/Core/Ui/assets/styles/buttons.css](../../App/Core/Ui/assets/styles/buttons.css), [App/Core/Ui/assets/styles/cards.css](../../App/Core/Ui/assets/styles/cards.css), [App/Core/Ui/assets/styles/cookie-consent-mobile.css](../../App/Core/Ui/assets/styles/cookie-consent-mobile.css), [App/Core/Ui/assets/styles/load-more.css](../../App/Core/Ui/assets/styles/load-more.css), [App/Core/Ui/assets/styles/modal-confirm-buttons.css](../../App/Core/Ui/assets/styles/modal-confirm-buttons.css), [App/Core/Ui/assets/styles/modal-workspace-desktop.css](../../App/Core/Ui/assets/styles/modal-workspace-desktop.css), [App/Core/Ui/assets/styles/popovers.css](../../App/Core/Ui/assets/styles/popovers.css), [App/Core/Ui/assets/styles/public-workspace.css](../../App/Core/Ui/assets/styles/public-workspace.css), [App/Core/Ui/assets/styles/reset.css](../../App/Core/Ui/assets/styles/reset.css), [modules/Social/assets/site/styles/public-list-header-mobile.css](../../modules/Social/assets/site/styles/public-list-header-mobile.css), [modules/Social/assets/status/styles/status-editing.css](../../modules/Social/assets/status/styles/status-editing.css) |
| `btn-danger` | [App/Core/Ui/assets/styles/buttons.css](../../App/Core/Ui/assets/styles/buttons.css) |
| `btn-ghost` | [App/Core/Ui/assets/styles/buttons.css](../../App/Core/Ui/assets/styles/buttons.css) |
| `btn-group` | [App/Core/Ui/assets/styles/buttons.css](../../App/Core/Ui/assets/styles/buttons.css) |
| `btn-icon` | [App/Core/Ui/assets/styles/buttons.css](../../App/Core/Ui/assets/styles/buttons.css) |
| `btn-primary` | [App/Core/Ui/assets/styles/buttons.css](../../App/Core/Ui/assets/styles/buttons.css) |
| `btn-secondary` | [App/Core/Ui/assets/styles/buttons.css](../../App/Core/Ui/assets/styles/buttons.css) |
| `btn-sm` | [App/Core/Ui/assets/styles/buttons.css](../../App/Core/Ui/assets/styles/buttons.css) |
| `captcha-provider` | [App/Core/Security/assets/styles/captcha.css](../../App/Core/Security/assets/styles/captcha.css) |
| `captcha-widget` | [App/Core/Security/assets/styles/captcha.css](../../App/Core/Security/assets/styles/captcha.css) |
| `card` | [App/Core/Ui/assets/admin/styles/admin-navigation-and-content.css](../../App/Core/Ui/assets/admin/styles/admin-navigation-and-content.css), [App/Core/Ui/assets/styles/cards.css](../../App/Core/Ui/assets/styles/cards.css), [App/Core/Ui/assets/styles/containers-mobile.css](../../App/Core/Ui/assets/styles/containers-mobile.css), [App/Core/Ui/assets/styles/tables.css](../../App/Core/Ui/assets/styles/tables.css) |
| `card-body` | [App/Core/Ui/assets/styles/cards-mobile.css](../../App/Core/Ui/assets/styles/cards-mobile.css), [App/Core/Ui/assets/styles/cards.css](../../App/Core/Ui/assets/styles/cards.css), [App/Core/Ui/assets/styles/tables.css](../../App/Core/Ui/assets/styles/tables.css) |
| `card-footer` | [App/Core/Ui/assets/styles/cards-mobile.css](../../App/Core/Ui/assets/styles/cards-mobile.css), [App/Core/Ui/assets/styles/cards.css](../../App/Core/Ui/assets/styles/cards.css) |
| `card-header` | [App/Core/Ui/assets/admin/styles/admin-shell-desktop.css](../../App/Core/Ui/assets/admin/styles/admin-shell-desktop.css), [App/Core/Ui/assets/styles/cards-mobile.css](../../App/Core/Ui/assets/styles/cards-mobile.css), [App/Core/Ui/assets/styles/cards.css](../../App/Core/Ui/assets/styles/cards.css), [modules/Social/assets/site/styles/public-sidebar.css](../../modules/Social/assets/site/styles/public-sidebar.css) |
| `check-card` | [App/Core/Ui/assets/styles/check-card.css](../../App/Core/Ui/assets/styles/check-card.css) |
| `check-line` | [App/Core/Ui/assets/styles/check-line.css](../../App/Core/Ui/assets/styles/check-line.css) |
| `cluster` | [App/Core/Ui/assets/styles/buttons.css](../../App/Core/Ui/assets/styles/buttons.css) |
| `code-block` | [App/Core/Ui/assets/styles/code-block.css](../../App/Core/Ui/assets/styles/code-block.css) |
| `container` | [App/Core/Ui/assets/styles/containers-mobile.css](../../App/Core/Ui/assets/styles/containers-mobile.css), [App/Core/Ui/assets/styles/layout.css](../../App/Core/Ui/assets/styles/layout.css) |
| `container-sm` | [App/Core/Ui/assets/styles/layout.css](../../App/Core/Ui/assets/styles/layout.css) |
| `content-image-actions` | [App/Core/Ui/assets/styles/content-images.css](../../App/Core/Ui/assets/styles/content-images.css) |
| `content-image-preview` | [App/Core/Ui/assets/styles/content-images.css](../../App/Core/Ui/assets/styles/content-images.css) |
| `content-image-preview-empty` | [App/Core/Ui/assets/styles/content-images.css](../../App/Core/Ui/assets/styles/content-images.css) |
| `context-menu` | [App/Core/Ui/assets/styles/context-menu-trigger.css](../../App/Core/Ui/assets/styles/context-menu-trigger.css), [modules/Social/assets/status/styles/comment-menu.css](../../modules/Social/assets/status/styles/comment-menu.css) |
| `context-menu-action` | [App/Core/Ui/assets/styles/buttons.css](../../App/Core/Ui/assets/styles/buttons.css), [App/Core/Ui/assets/styles/context-menu-actions.css](../../App/Core/Ui/assets/styles/context-menu-actions.css) |
| `cookie-consent` | [App/Core/Ui/assets/styles/cookie-consent-mobile.css](../../App/Core/Ui/assets/styles/cookie-consent-mobile.css), [App/Core/Ui/assets/styles/cookie-consent.css](../../App/Core/Ui/assets/styles/cookie-consent.css) |
| `cookie-consent-actions` | [App/Core/Ui/assets/styles/cookie-consent-mobile.css](../../App/Core/Ui/assets/styles/cookie-consent-mobile.css), [App/Core/Ui/assets/styles/cookie-consent.css](../../App/Core/Ui/assets/styles/cookie-consent.css) |
| `cookie-consent-copy` | [App/Core/Ui/assets/styles/cookie-consent.css](../../App/Core/Ui/assets/styles/cookie-consent.css) |
| `dashboard-grid` | [App/Core/Ui/assets/styles/dashboard.css](../../App/Core/Ui/assets/styles/dashboard.css) |
| `desktop-only` | [App/Core/Ui/assets/styles/visibility.css](../../App/Core/Ui/assets/styles/visibility.css) |
| `disclosure-body` | [App/Core/Ui/assets/styles/disclosure.css](../../App/Core/Ui/assets/styles/disclosure.css), [App/Core/Ui/assets/styles/tables.css](../../App/Core/Ui/assets/styles/tables.css) |
| `disclosure-chevron` | [App/Core/Ui/assets/styles/disclosure.css](../../App/Core/Ui/assets/styles/disclosure.css) |
| `disclosure-heading` | [App/Core/Ui/assets/styles/disclosure.css](../../App/Core/Ui/assets/styles/disclosure.css) |
| `disclosure-item` | [App/Core/Ui/assets/styles/disclosure.css](../../App/Core/Ui/assets/styles/disclosure.css) |
| `disclosure-list` | [App/Core/Ui/assets/styles/disclosure.css](../../App/Core/Ui/assets/styles/disclosure.css) |
| `disclosure-summary` | [App/Core/Ui/assets/styles/disclosure.css](../../App/Core/Ui/assets/styles/disclosure.css) |
| `empty-state` | [App/Core/Ui/assets/styles/empty-state.css](../../App/Core/Ui/assets/styles/empty-state.css), [App/Core/Ui/assets/styles/tables-mobile.css](../../App/Core/Ui/assets/styles/tables-mobile.css) |
| `empty-state-compact` | [App/Core/Ui/assets/styles/empty-state.css](../../App/Core/Ui/assets/styles/empty-state.css) |
| `empty-state-icon` | [App/Core/Ui/assets/styles/empty-state.css](../../App/Core/Ui/assets/styles/empty-state.css) |
| `empty-state-label` | [App/Core/Ui/assets/styles/empty-state.css](../../App/Core/Ui/assets/styles/empty-state.css) |
| `field` | [App/Core/Ui/assets/styles/fields.css](../../App/Core/Ui/assets/styles/fields.css), [App/Core/Ui/assets/styles/filter-menu.css](../../App/Core/Ui/assets/styles/filter-menu.css) |
| `field-error` | [App/Core/Ui/assets/styles/fields.css](../../App/Core/Ui/assets/styles/fields.css) |
| `field-inline` | [App/Core/Ui/assets/styles/field-inline-desktop.css](../../App/Core/Ui/assets/styles/field-inline-desktop.css), [App/Core/Ui/assets/styles/field-inline.css](../../App/Core/Ui/assets/styles/field-inline.css) |
| `filter-chip` | [App/Core/Ui/assets/styles/filter-chips.css](../../App/Core/Ui/assets/styles/filter-chips.css) |
| `filter-menu-panel` | [App/Core/Ui/assets/styles/filter-menu.css](../../App/Core/Ui/assets/styles/filter-menu.css) |
| `following-modal-grid` | [modules/Social/assets/users/styles/following-mobile.css](../../modules/Social/assets/users/styles/following-mobile.css), [modules/Social/assets/users/styles/profile.css](../../modules/Social/assets/users/styles/profile.css) |
| `gap-1` | [App/Core/Ui/assets/styles/buttons.css](../../App/Core/Ui/assets/styles/buttons.css) |
| `gap-2` | [App/Core/Ui/assets/styles/buttons.css](../../App/Core/Ui/assets/styles/buttons.css) |
| `global-search` | [App/Core/Ui/assets/styles/global-search-controls.css](../../App/Core/Ui/assets/styles/global-search-controls.css), [App/Core/Ui/assets/styles/global-search.css](../../App/Core/Ui/assets/styles/global-search.css), [App/Core/Ui/assets/styles/navbar-mobile.css](../../App/Core/Ui/assets/styles/navbar-mobile.css) |
| `global-search-heading` | [App/Core/Ui/assets/styles/global-search-controls.css](../../App/Core/Ui/assets/styles/global-search-controls.css) |
| `global-search-input` | [App/Core/Ui/assets/styles/global-search-controls.css](../../App/Core/Ui/assets/styles/global-search-controls.css), [App/Core/Ui/assets/styles/global-search-mobile.css](../../App/Core/Ui/assets/styles/global-search-mobile.css) |
| `global-search-results` | [App/Core/Ui/assets/styles/global-search-controls.css](../../App/Core/Ui/assets/styles/global-search-controls.css) |
| `global-search-section` | [App/Core/Ui/assets/styles/global-search-controls.css](../../App/Core/Ui/assets/styles/global-search-controls.css) |
| `grid` | [App/Core/Ui/assets/styles/buttons.css](../../App/Core/Ui/assets/styles/buttons.css) |
| `grid-span-full` | [App/Core/Ui/assets/styles/buttons.css](../../App/Core/Ui/assets/styles/buttons.css) |
| `has-editor-suggestions` | [App/Core/Ui/assets/styles/modal.css](../../App/Core/Ui/assets/styles/modal.css) |
| `has-image` | [modules/Social/assets/content/styles/mobile.css](../../modules/Social/assets/content/styles/mobile.css), [modules/Social/assets/content/styles/status-content.css](../../modules/Social/assets/content/styles/status-content.css) |
| `has-modal` | [App/Core/Ui/assets/styles/reset.css](../../App/Core/Ui/assets/styles/reset.css) |
| `has-unread` | [App/Core/Notifications/assets/styles/notification-preview.css](../../App/Core/Notifications/assets/styles/notification-preview.css) |
| `hashtag` | [modules/Social/assets/content/styles/hashtags.css](../../modules/Social/assets/content/styles/hashtags.css) |
| `help` | [App/Core/Ui/assets/styles/fields.css](../../App/Core/Ui/assets/styles/fields.css) |
| `hidden` | [App/Core/Ui/assets/styles/buttons.css](../../App/Core/Ui/assets/styles/buttons.css) |
| `home-feed-app` | [modules/Social/assets/status/styles/home-feed-mobile.css](../../modules/Social/assets/status/styles/home-feed-mobile.css), [modules/Social/assets/status/styles/home-feed-switch-mobile.css](../../modules/Social/assets/status/styles/home-feed-switch-mobile.css), [modules/Social/assets/status/styles/home-feed.css](../../modules/Social/assets/status/styles/home-feed.css) |
| `home-feed-section` | [modules/Social/assets/status/styles/feedback-mobile.css](../../modules/Social/assets/status/styles/feedback-mobile.css), [modules/Social/assets/status/styles/home-feed.css](../../modules/Social/assets/status/styles/home-feed.css) |
| `home-feed-switch` | [modules/Social/assets/site/styles/home-feed-toolbar.css](../../modules/Social/assets/site/styles/home-feed-toolbar.css) |
| `home-feed-toolbar` | [modules/Social/assets/site/styles/home-feed-toolbar.css](../../modules/Social/assets/site/styles/home-feed-toolbar.css) |
| `icon` | [App/Core/Identity/assets/styles/avatar-upload.css](../../App/Core/Identity/assets/styles/avatar-upload.css), [App/Core/Ui/assets/styles/disclosure.css](../../App/Core/Ui/assets/styles/disclosure.css), [App/Core/Ui/assets/styles/filter-chips.css](../../App/Core/Ui/assets/styles/filter-chips.css), [App/Core/Ui/assets/styles/identity-rows.css](../../App/Core/Ui/assets/styles/identity-rows.css), [App/Core/Ui/assets/styles/input-icon.css](../../App/Core/Ui/assets/styles/input-icon.css), [App/Core/Ui/assets/styles/navbar.css](../../App/Core/Ui/assets/styles/navbar.css), [App/Core/Ui/assets/styles/reset.css](../../App/Core/Ui/assets/styles/reset.css), [modules/Social/assets/content/styles/discussion-editing.css](../../modules/Social/assets/content/styles/discussion-editing.css), [modules/Social/assets/content/styles/status-content.css](../../modules/Social/assets/content/styles/status-content.css), [modules/Social/assets/users/styles/profile.css](../../modules/Social/assets/users/styles/profile.css) |
| `icon-lg` | [App/Core/Ui/assets/styles/reset.css](../../App/Core/Ui/assets/styles/reset.css) |
| `identity-copy` | [App/Core/Ui/assets/styles/identity-rows.css](../../App/Core/Ui/assets/styles/identity-rows.css) |
| `identity-copy-truncate` | [App/Core/Ui/assets/styles/identity-rows.css](../../App/Core/Ui/assets/styles/identity-rows.css) |
| `identity-row` | [App/Core/Notifications/assets/styles/notification-items.css](../../App/Core/Notifications/assets/styles/notification-items.css), [App/Core/Ui/assets/styles/identity-rows.css](../../App/Core/Ui/assets/styles/identity-rows.css) |
| `identity-row-compact` | [App/Core/Ui/assets/styles/identity-rows.css](../../App/Core/Ui/assets/styles/identity-rows.css) |
| `identity-row-inset` | [App/Core/Ui/assets/styles/identity-rows.css](../../App/Core/Ui/assets/styles/identity-rows.css) |
| `image-preview-contain` | [App/Core/Ui/assets/styles/content-images-contain.css](../../App/Core/Ui/assets/styles/content-images-contain.css) |
| `inline-flex` | [App/Core/Ui/assets/styles/buttons.css](../../App/Core/Ui/assets/styles/buttons.css) |
| `input` | [App/Core/Ui/assets/styles/fields.css](../../App/Core/Ui/assets/styles/fields.css), [App/Core/Ui/assets/styles/input-icon.css](../../App/Core/Ui/assets/styles/input-icon.css) |
| `input-icon` | [App/Core/Ui/assets/admin/styles/admin-lists.css](../../App/Core/Ui/assets/admin/styles/admin-lists.css), [App/Core/Ui/assets/styles/input-icon.css](../../App/Core/Ui/assets/styles/input-icon.css) |
| `is-active` | [App/Core/Ui/assets/styles/pagination-desktop.css](../../App/Core/Ui/assets/styles/pagination-desktop.css), [App/Core/Ui/assets/styles/pagination.css](../../App/Core/Ui/assets/styles/pagination.css), [modules/Social/assets/content/styles/discussion-content.css](../../modules/Social/assets/content/styles/discussion-content.css), [modules/Social/assets/content/styles/discussion-editing.css](../../modules/Social/assets/content/styles/discussion-editing.css), [modules/Social/assets/content/styles/status-content.css](../../modules/Social/assets/content/styles/status-content.css), [modules/Social/assets/content/styles/status-editing.css](../../modules/Social/assets/content/styles/status-editing.css) |
| `is-child` | [modules/Social/assets/content/styles/discussion-content.css](../../modules/Social/assets/content/styles/discussion-content.css), [modules/Social/assets/content/styles/discussion-mobile.css](../../modules/Social/assets/content/styles/discussion-mobile.css) |
| `is-danger` | [App/Core/Ui/assets/styles/context-menu-actions.css](../../App/Core/Ui/assets/styles/context-menu-actions.css) |
| `is-image-missing` | [modules/Social/assets/content/styles/status-content.css](../../modules/Social/assets/content/styles/status-content.css) |
| `is-image-ready` | [modules/Social/assets/content/styles/status-content.css](../../modules/Social/assets/content/styles/status-content.css) |
| `is-limit` | [modules/Social/assets/content/styles/status-editing.css](../../modules/Social/assets/content/styles/status-editing.css) |
| `is-loading` | [App/Core/Ui/assets/styles/load-more.css](../../App/Core/Ui/assets/styles/load-more.css), [App/Core/Ui/assets/styles/loading.css](../../App/Core/Ui/assets/styles/loading.css), [modules/Social/assets/status/styles/composer-loading.css](../../modules/Social/assets/status/styles/composer-loading.css) |
| `is-reply` | [modules/Social/assets/content/styles/discussion-editing.css](../../modules/Social/assets/content/styles/discussion-editing.css), [modules/Social/assets/content/styles/discussion-mobile.css](../../modules/Social/assets/content/styles/discussion-mobile.css) |
| `is-resource-text` | [App/Core/Ui/assets/styles/resource-text.css](../../App/Core/Ui/assets/styles/resource-text.css) |
| `is-unread` | [App/Core/Notifications/assets/styles/notification-items.css](../../App/Core/Notifications/assets/styles/notification-items.css), [App/Core/Ui/assets/styles/identity-rows.css](../../App/Core/Ui/assets/styles/identity-rows.css) |
| `is-warning` | [modules/Social/assets/content/styles/status-editing.css](../../modules/Social/assets/content/styles/status-editing.css) |
| `justify-between` | [App/Core/Ui/assets/styles/buttons.css](../../App/Core/Ui/assets/styles/buttons.css) |
| `justify-end` | [App/Core/Ui/assets/styles/buttons.css](../../App/Core/Ui/assets/styles/buttons.css) |
| `label` | [App/Core/Ui/assets/styles/field-inline.css](../../App/Core/Ui/assets/styles/field-inline.css), [App/Core/Ui/assets/styles/fields.css](../../App/Core/Ui/assets/styles/fields.css), [modules/Social/assets/status/styles/status-editing.css](../../modules/Social/assets/status/styles/status-editing.css) |
| `language-flag` | [App/Core/Ui/assets/styles/language.css](../../App/Core/Ui/assets/styles/language.css) |
| `language-menu` | [App/Core/Ui/assets/styles/language.css](../../App/Core/Ui/assets/styles/language.css) |
| `language-menu-link` | [App/Core/Ui/assets/styles/language.css](../../App/Core/Ui/assets/styles/language.css) |
| `language-menu-list` | [App/Core/Ui/assets/styles/language.css](../../App/Core/Ui/assets/styles/language.css) |
| `language-suggestion` | [App/Core/Ui/assets/styles/language.css](../../App/Core/Ui/assets/styles/language.css) |
| `language-suggestion-close` | [App/Core/Ui/assets/styles/language.css](../../App/Core/Ui/assets/styles/language.css) |
| `language-suggestion-inner` | [App/Core/Ui/assets/styles/language.css](../../App/Core/Ui/assets/styles/language.css) |
| `link-button` | [App/Core/Ui/assets/styles/buttons.css](../../App/Core/Ui/assets/styles/buttons.css) |
| `load-more` | [App/Core/Ui/assets/styles/load-more.css](../../App/Core/Ui/assets/styles/load-more.css) |
| `load-more-state` | [App/Core/Ui/assets/styles/load-more.css](../../App/Core/Ui/assets/styles/load-more.css) |
| `m-0` | [App/Core/Ui/assets/styles/buttons.css](../../App/Core/Ui/assets/styles/buttons.css) |
| `max-w-auth-sm` | [App/Core/Ui/assets/styles/buttons.css](../../App/Core/Ui/assets/styles/buttons.css) |
| `mb-0` | [App/Core/Ui/assets/styles/buttons.css](../../App/Core/Ui/assets/styles/buttons.css) |
| `md:grid-2` | [App/Core/Ui/assets/styles/grid-desktop.css](../../App/Core/Ui/assets/styles/grid-desktop.css) |
| `md:grid-3` | [App/Core/Ui/assets/styles/grid-desktop.css](../../App/Core/Ui/assets/styles/grid-desktop.css) |
| `md:grid-4` | [App/Core/Ui/assets/styles/grid-desktop.css](../../App/Core/Ui/assets/styles/grid-desktop.css) |
| `mention-link` | [modules/Social/assets/content/styles/status-text.css](../../modules/Social/assets/content/styles/status-text.css) |
| `menu-panel` | [App/Core/Ui/assets/styles/context-menu-actions.css](../../App/Core/Ui/assets/styles/context-menu-actions.css) |
| `min-w-0` | [App/Core/Ui/assets/styles/visibility.css](../../App/Core/Ui/assets/styles/visibility.css) |
| `modal` | [App/Core/Ui/assets/admin/styles/admin-navigation-and-content.css](../../App/Core/Ui/assets/admin/styles/admin-navigation-and-content.css), [App/Core/Ui/assets/styles/mobile-inputs-and-dialogs.css](../../App/Core/Ui/assets/styles/mobile-inputs-and-dialogs.css), [App/Core/Ui/assets/styles/modal-confirm-buttons.css](../../App/Core/Ui/assets/styles/modal-confirm-buttons.css), [App/Core/Ui/assets/styles/modal-layout.css](../../App/Core/Ui/assets/styles/modal-layout.css), [App/Core/Ui/assets/styles/modal-workspace-desktop.css](../../App/Core/Ui/assets/styles/modal-workspace-desktop.css), [App/Core/Ui/assets/styles/modal.css](../../App/Core/Ui/assets/styles/modal.css) |
| `modal-backdrop` | [App/Core/Ui/assets/styles/modal.css](../../App/Core/Ui/assets/styles/modal.css) |
| `modal-body` | [App/Core/Ui/assets/styles/mobile-inputs-and-dialogs.css](../../App/Core/Ui/assets/styles/mobile-inputs-and-dialogs.css), [App/Core/Ui/assets/styles/modal-layout.css](../../App/Core/Ui/assets/styles/modal-layout.css), [App/Core/Ui/assets/styles/modal-workspace-desktop.css](../../App/Core/Ui/assets/styles/modal-workspace-desktop.css) |
| `modal-confirm-message` | [App/Core/Ui/assets/styles/modal-layout.css](../../App/Core/Ui/assets/styles/modal-layout.css) |
| `modal-editor-actions` | [App/Core/Ui/assets/styles/modal-layout.css](../../App/Core/Ui/assets/styles/modal-layout.css) |
| `modal-editor-destructive` | [App/Core/Ui/assets/styles/modal-layout.css](../../App/Core/Ui/assets/styles/modal-layout.css) |
| `modal-footer` | [App/Core/Ui/assets/styles/modal-confirm-buttons.css](../../App/Core/Ui/assets/styles/modal-confirm-buttons.css), [App/Core/Ui/assets/styles/modal-layout.css](../../App/Core/Ui/assets/styles/modal-layout.css), [App/Core/Ui/assets/styles/modal-workspace-desktop.css](../../App/Core/Ui/assets/styles/modal-workspace-desktop.css) |
| `modal-header` | [App/Core/Ui/assets/styles/modal-layout.css](../../App/Core/Ui/assets/styles/modal-layout.css), [App/Core/Ui/assets/styles/modal-workspace-desktop.css](../../App/Core/Ui/assets/styles/modal-workspace-desktop.css) |
| `modal-panel` | [App/Core/Ui/assets/styles/mobile-inputs-and-dialogs.css](../../App/Core/Ui/assets/styles/mobile-inputs-and-dialogs.css), [App/Core/Ui/assets/styles/modal-layout.css](../../App/Core/Ui/assets/styles/modal-layout.css), [App/Core/Ui/assets/styles/modal-workspace-desktop.css](../../App/Core/Ui/assets/styles/modal-workspace-desktop.css), [App/Core/Ui/assets/styles/modal.css](../../App/Core/Ui/assets/styles/modal.css) |
| `modal-tab-switch` | [App/Core/Ui/assets/styles/modal-layout.css](../../App/Core/Ui/assets/styles/modal-layout.css) |
| `modal-tabs` | [App/Core/Ui/assets/styles/modal-layout.css](../../App/Core/Ui/assets/styles/modal-layout.css), [App/Core/Ui/assets/styles/modal-workspace-desktop.css](../../App/Core/Ui/assets/styles/modal-workspace-desktop.css) |
| `mx-auto` | [App/Core/Ui/assets/styles/buttons.css](../../App/Core/Ui/assets/styles/buttons.css) |
| `nav-badge` | [App/Core/Ui/assets/styles/nav-badge.css](../../App/Core/Ui/assets/styles/nav-badge.css) |
| `nav-link` | [App/Core/Ui/assets/styles/navbar.css](../../App/Core/Ui/assets/styles/navbar.css), [App/Core/Ui/assets/styles/reset.css](../../App/Core/Ui/assets/styles/reset.css) |
| `nav-link-icon` | [App/Core/Ui/assets/styles/navbar-mobile.css](../../App/Core/Ui/assets/styles/navbar-mobile.css), [App/Core/Ui/assets/styles/navbar.css](../../App/Core/Ui/assets/styles/navbar.css) |
| `nav-links` | [App/Core/Ui/assets/styles/navbar-mobile.css](../../App/Core/Ui/assets/styles/navbar-mobile.css), [App/Core/Ui/assets/styles/navbar.css](../../App/Core/Ui/assets/styles/navbar.css) |
| `navbar` | [App/Core/Ui/assets/styles/navbar.css](../../App/Core/Ui/assets/styles/navbar.css) |
| `navbar-brand` | [App/Core/Ui/assets/styles/navbar-mobile.css](../../App/Core/Ui/assets/styles/navbar-mobile.css), [App/Core/Ui/assets/styles/navbar.css](../../App/Core/Ui/assets/styles/navbar.css) |
| `navbar-inner` | [App/Core/Ui/assets/styles/navbar-mobile.css](../../App/Core/Ui/assets/styles/navbar-mobile.css), [App/Core/Ui/assets/styles/navbar.css](../../App/Core/Ui/assets/styles/navbar.css) |
| `notification-actions` | [App/Core/Notifications/assets/styles/notification-items.css](../../App/Core/Notifications/assets/styles/notification-items.css) |
| `notification-heading` | [App/Core/Notifications/assets/styles/notification-items.css](../../App/Core/Notifications/assets/styles/notification-items.css) |
| `notification-item` | [App/Core/Notifications/assets/styles/notification-items.css](../../App/Core/Notifications/assets/styles/notification-items.css) |
| `notification-nav-link` | [App/Core/Notifications/assets/styles/notification-nav.css](../../App/Core/Notifications/assets/styles/notification-nav.css), [App/Core/Notifications/assets/styles/notification-preview.css](../../App/Core/Notifications/assets/styles/notification-preview.css) |
| `notification-panel` | [App/Core/Notifications/assets/styles/notification-preview.css](../../App/Core/Notifications/assets/styles/notification-preview.css) |
| `notification-preview-header` | [App/Core/Notifications/assets/styles/notification-preview.css](../../App/Core/Notifications/assets/styles/notification-preview.css) |
| `notification-preview-item` | [App/Core/Notifications/assets/styles/notification-preview.css](../../App/Core/Notifications/assets/styles/notification-preview.css) |
| `notification-preview-list` | [App/Core/Notifications/assets/styles/notification-preview.css](../../App/Core/Notifications/assets/styles/notification-preview.css) |
| `notification-preview-more` | [App/Core/Notifications/assets/styles/notification-preview.css](../../App/Core/Notifications/assets/styles/notification-preview.css) |
| `pagination` | [App/Core/Ui/assets/admin/styles/admin-shell-desktop.css](../../App/Core/Ui/assets/admin/styles/admin-shell-desktop.css), [App/Core/Ui/assets/styles/modal-layout.css](../../App/Core/Ui/assets/styles/modal-layout.css), [App/Core/Ui/assets/styles/pagination.css](../../App/Core/Ui/assets/styles/pagination.css) |
| `pagination-ellipsis` | [App/Core/Ui/assets/styles/pagination-desktop.css](../../App/Core/Ui/assets/styles/pagination-desktop.css), [App/Core/Ui/assets/styles/pagination.css](../../App/Core/Ui/assets/styles/pagination.css) |
| `pagination-link` | [App/Core/Ui/assets/styles/pagination-desktop.css](../../App/Core/Ui/assets/styles/pagination-desktop.css), [App/Core/Ui/assets/styles/pagination.css](../../App/Core/Ui/assets/styles/pagination.css) |
| `pagination-list` | [App/Core/Ui/assets/styles/pagination-desktop.css](../../App/Core/Ui/assets/styles/pagination-desktop.css), [App/Core/Ui/assets/styles/pagination.css](../../App/Core/Ui/assets/styles/pagination.css) |
| `pagination-next` | [App/Core/Ui/assets/styles/pagination-desktop.css](../../App/Core/Ui/assets/styles/pagination-desktop.css), [App/Core/Ui/assets/styles/pagination.css](../../App/Core/Ui/assets/styles/pagination.css) |
| `pagination-prev` | [App/Core/Ui/assets/styles/pagination-desktop.css](../../App/Core/Ui/assets/styles/pagination-desktop.css), [App/Core/Ui/assets/styles/pagination.css](../../App/Core/Ui/assets/styles/pagination.css) |
| `pagination-summary` | [App/Core/Ui/assets/styles/pagination.css](../../App/Core/Ui/assets/styles/pagination.css) |
| `popover-panel` | [App/Core/Ui/assets/styles/popovers.css](../../App/Core/Ui/assets/styles/popovers.css) |
| `profile-actions` | [modules/Social/assets/users/styles/profile.css](../../modules/Social/assets/users/styles/profile.css) |
| `profile-avatar-button` | [modules/Social/assets/users/styles/profile-avatar.css](../../modules/Social/assets/users/styles/profile-avatar.css) |
| `profile-card` | [modules/Social/assets/users/styles/profile.css](../../modules/Social/assets/users/styles/profile.css) |
| `profile-card-body` | [modules/Social/assets/users/styles/profile.css](../../modules/Social/assets/users/styles/profile.css) |
| `profile-details` | [modules/Social/assets/users/styles/profile.css](../../modules/Social/assets/users/styles/profile.css) |
| `profile-edit-toggle` | [modules/Social/assets/users/styles/profile.css](../../modules/Social/assets/users/styles/profile.css) |
| `profile-editable-text` | [modules/Social/assets/users/styles/profile-details.css](../../modules/Social/assets/users/styles/profile-details.css) |
| `profile-identity` | [modules/Social/assets/users/styles/profile.css](../../modules/Social/assets/users/styles/profile.css) |
| `profile-identity-main` | [modules/Social/assets/users/styles/profile.css](../../modules/Social/assets/users/styles/profile.css) |
| `profile-layout` | [modules/Social/assets/users/styles/profile-layout-desktop.css](../../modules/Social/assets/users/styles/profile-layout-desktop.css), [modules/Social/assets/users/styles/profile.css](../../modules/Social/assets/users/styles/profile.css) |
| `profile-main` | [modules/Social/assets/status/styles/home-feed.css](../../modules/Social/assets/status/styles/home-feed.css), [modules/Social/assets/users/styles/profile-main-desktop.css](../../modules/Social/assets/users/styles/profile-main-desktop.css), [modules/Social/assets/users/styles/profile.css](../../modules/Social/assets/users/styles/profile.css) |
| `profile-member-since` | [modules/Social/assets/users/styles/profile.css](../../modules/Social/assets/users/styles/profile.css) |
| `profile-name` | [modules/Social/assets/users/styles/profile.css](../../modules/Social/assets/users/styles/profile.css) |
| `profile-sidebar` | [modules/Social/assets/users/styles/profile.css](../../modules/Social/assets/users/styles/profile.css) |
| `profile-sidebar-stack` | [modules/Social/assets/site/styles/sidebar-sticky.css](../../modules/Social/assets/site/styles/sidebar-sticky.css), [modules/Social/assets/users/styles/profile.css](../../modules/Social/assets/users/styles/profile.css) |
| `profile-stat` | [modules/Social/assets/users/styles/profile.css](../../modules/Social/assets/users/styles/profile.css) |
| `profile-stat-button` | [modules/Social/assets/users/styles/profile.css](../../modules/Social/assets/users/styles/profile.css) |
| `profile-stats` | [modules/Social/assets/users/styles/profile-details.css](../../modules/Social/assets/users/styles/profile-details.css), [modules/Social/assets/users/styles/profile.css](../../modules/Social/assets/users/styles/profile.css) |
| `public-content-meta` | [modules/Social/assets/site/styles/public-content-meta.css](../../modules/Social/assets/site/styles/public-content-meta.css), [modules/Social/assets/status/styles/author-meta.css](../../modules/Social/assets/status/styles/author-meta.css) |
| `public-layout` | [modules/Social/assets/site/styles/public-layout-desktop.css](../../modules/Social/assets/site/styles/public-layout-desktop.css), [modules/Social/assets/site/styles/public-layout.css](../../modules/Social/assets/site/styles/public-layout.css) |
| `public-list-header` | [modules/Social/assets/site/styles/public-list-header-inset-mobile.css](../../modules/Social/assets/site/styles/public-list-header-inset-mobile.css), [modules/Social/assets/site/styles/public-list-header-mobile.css](../../modules/Social/assets/site/styles/public-list-header-mobile.css), [modules/Social/assets/site/styles/public-list-header.css](../../modules/Social/assets/site/styles/public-list-header.css) |
| `public-list-header-actions` | [modules/Social/assets/site/styles/public-list-header-mobile.css](../../modules/Social/assets/site/styles/public-list-header-mobile.css) |
| `public-list-title` | [modules/Social/assets/site/styles/public-list-header-mobile.css](../../modules/Social/assets/site/styles/public-list-header-mobile.css), [modules/Social/assets/site/styles/public-list-header.css](../../modules/Social/assets/site/styles/public-list-header.css) |
| `public-sidebar` | [modules/Social/assets/site/styles/public-sidebar.css](../../modules/Social/assets/site/styles/public-sidebar.css), [modules/Social/assets/site/styles/sidebar-sticky.css](../../modules/Social/assets/site/styles/sidebar-sticky.css) |
| `public-sidebar-card` | [modules/Social/assets/site/styles/public-sidebar.css](../../modules/Social/assets/site/styles/public-sidebar.css) |
| `public-sidebar-footer` | [modules/Social/assets/site/styles/public-sidebar-footer.css](../../modules/Social/assets/site/styles/public-sidebar-footer.css) |
| `public-workspace` | [App/Core/Ui/assets/styles/public-workspace.css](../../App/Core/Ui/assets/styles/public-workspace.css) |
| `public-workspace-nav` | [App/Core/Ui/assets/styles/public-workspace.css](../../App/Core/Ui/assets/styles/public-workspace.css) |
| `result-item` | [App/Core/Ui/assets/styles/result-list.css](../../App/Core/Ui/assets/styles/result-list.css) |
| `result-list` | [App/Core/Ui/assets/styles/result-list.css](../../App/Core/Ui/assets/styles/result-list.css) |
| `section` | [App/Core/Ui/assets/styles/cards-mobile.css](../../App/Core/Ui/assets/styles/cards-mobile.css), [App/Core/Ui/assets/styles/containers-mobile.css](../../App/Core/Ui/assets/styles/containers-mobile.css), [App/Core/Ui/assets/styles/layout.css](../../App/Core/Ui/assets/styles/layout.css), [App/Core/Ui/assets/styles/section-desktop.css](../../App/Core/Ui/assets/styles/section-desktop.css), [modules/Social/assets/site/styles/public-list-header-inset-mobile.css](../../modules/Social/assets/site/styles/public-list-header-inset-mobile.css) |
| `select` | [App/Core/Ui/assets/styles/fields.css](../../App/Core/Ui/assets/styles/fields.css), [App/Core/Ui/assets/styles/modal-layout.css](../../App/Core/Ui/assets/styles/modal-layout.css) |
| `skip-link` | [App/Core/Ui/assets/styles/reset.css](../../App/Core/Ui/assets/styles/reset.css) |
| `sm` | [App/Core/Ui/assets/styles/avatar-sizes.css](../../App/Core/Ui/assets/styles/avatar-sizes.css), [App/Core/Ui/assets/styles/buttons.css](../../App/Core/Ui/assets/styles/buttons.css) |
| `sm:grid-2` | [App/Core/Ui/assets/styles/grid-desktop.css](../../App/Core/Ui/assets/styles/grid-desktop.css) |
| `split` | [App/Core/Ui/assets/styles/buttons.css](../../App/Core/Ui/assets/styles/buttons.css), [App/Core/Ui/assets/styles/cards.css](../../App/Core/Ui/assets/styles/cards.css), [App/Core/Ui/assets/styles/split-desktop.css](../../App/Core/Ui/assets/styles/split-desktop.css) |
| `sr-only` | [App/Core/Ui/assets/styles/buttons.css](../../App/Core/Ui/assets/styles/buttons.css) |
| `stack` | [App/Core/Ui/assets/styles/buttons.css](../../App/Core/Ui/assets/styles/buttons.css), [App/Core/Ui/assets/styles/filter-menu.css](../../App/Core/Ui/assets/styles/filter-menu.css), [App/Core/Ui/assets/styles/layout.css](../../App/Core/Ui/assets/styles/layout.css) |
| `stack-gap-12` | [App/Core/Ui/assets/styles/buttons.css](../../App/Core/Ui/assets/styles/buttons.css) |
| `stack-gap-14` | [App/Core/Ui/assets/styles/buttons.css](../../App/Core/Ui/assets/styles/buttons.css) |
| `stack-gap-16` | [App/Core/Ui/assets/styles/buttons.css](../../App/Core/Ui/assets/styles/buttons.css) |
| `stack-gap-24` | [App/Core/Ui/assets/styles/buttons.css](../../App/Core/Ui/assets/styles/buttons.css) |
| `stack-gap-4` | [App/Core/Ui/assets/styles/buttons.css](../../App/Core/Ui/assets/styles/buttons.css) |
| `stack-gap-8` | [App/Core/Ui/assets/styles/buttons.css](../../App/Core/Ui/assets/styles/buttons.css) |
| `status-audio-card` | [modules/Social/assets/content/styles/status-content.css](../../modules/Social/assets/content/styles/status-content.css) |
| `status-audio-player` | [modules/Social/assets/content/styles/status-content.css](../../modules/Social/assets/content/styles/status-content.css) |
| `status-author` | [modules/Social/assets/status/styles/author-meta.css](../../modules/Social/assets/status/styles/author-meta.css), [modules/Social/assets/status/styles/status-header.css](../../modules/Social/assets/status/styles/status-header.css), [modules/Social/assets/status/styles/status-text.css](../../modules/Social/assets/status/styles/status-text.css) |
| `status-body` | [modules/Social/assets/content/styles/status-text.css](../../modules/Social/assets/content/styles/status-text.css), [modules/Social/assets/status/styles/status-detail.css](../../modules/Social/assets/status/styles/status-detail.css) |
| `status-card` | [modules/Social/assets/status/styles/status-feed.css](../../modules/Social/assets/status/styles/status-feed.css) |
| `status-card-body` | [modules/Social/assets/status/styles/status-feed.css](../../modules/Social/assets/status/styles/status-feed.css) |
| `status-comment` | [modules/Social/assets/content/styles/discussion-content.css](../../modules/Social/assets/content/styles/discussion-content.css), [modules/Social/assets/content/styles/discussion-mobile.css](../../modules/Social/assets/content/styles/discussion-mobile.css) |
| `status-comment-author` | [modules/Social/assets/content/styles/discussion-content.css](../../modules/Social/assets/content/styles/discussion-content.css) |
| `status-comment-body` | [modules/Social/assets/content/styles/discussion-editing.css](../../modules/Social/assets/content/styles/discussion-editing.css) |
| `status-comment-bubble` | [modules/Social/assets/content/styles/discussion-content.css](../../modules/Social/assets/content/styles/discussion-content.css) |
| `status-comment-diff-added` | [modules/Social/assets/content/styles/discussion-editing.css](../../modules/Social/assets/content/styles/discussion-editing.css) |
| `status-comment-diff-marker` | [modules/Social/assets/content/styles/discussion-editing.css](../../modules/Social/assets/content/styles/discussion-editing.css) |
| `status-comment-diff-removed` | [modules/Social/assets/content/styles/discussion-editing.css](../../modules/Social/assets/content/styles/discussion-editing.css) |
| `status-comment-editor` | [modules/Social/assets/content/styles/discussion-editing.css](../../modules/Social/assets/content/styles/discussion-editing.css) |
| `status-comment-form` | [modules/Social/assets/content/styles/discussion-editing.css](../../modules/Social/assets/content/styles/discussion-editing.css), [modules/Social/assets/content/styles/discussion-mobile.css](../../modules/Social/assets/content/styles/discussion-mobile.css) |
| `status-comment-heading` | [modules/Social/assets/content/styles/discussion-content.css](../../modules/Social/assets/content/styles/discussion-content.css), [modules/Social/assets/status/styles/comment-menu.css](../../modules/Social/assets/status/styles/comment-menu.css) |
| `status-comment-heading-time` | [modules/Social/assets/content/styles/discussion-content.css](../../modules/Social/assets/content/styles/discussion-content.css) |
| `status-comment-history` | [modules/Social/assets/content/styles/discussion-editing.css](../../modules/Social/assets/content/styles/discussion-editing.css) |
| `status-comment-history-diff` | [modules/Social/assets/content/styles/discussion-editing.css](../../modules/Social/assets/content/styles/discussion-editing.css) |
| `status-comment-history-entry` | [modules/Social/assets/content/styles/discussion-editing.css](../../modules/Social/assets/content/styles/discussion-editing.css) |
| `status-comment-history-meta` | [modules/Social/assets/content/styles/discussion-editing.css](../../modules/Social/assets/content/styles/discussion-editing.css) |
| `status-comment-input` | [modules/Social/assets/content/styles/discussion-editing.css](../../modules/Social/assets/content/styles/discussion-editing.css) |
| `status-comment-input-shell` | [modules/Social/assets/content/styles/discussion-editing.css](../../modules/Social/assets/content/styles/discussion-editing.css) |
| `status-comment-like` | [modules/Social/assets/content/styles/discussion-editing.css](../../modules/Social/assets/content/styles/discussion-editing.css) |
| `status-comment-like-button` | [modules/Social/assets/content/styles/discussion-content.css](../../modules/Social/assets/content/styles/discussion-content.css), [modules/Social/assets/content/styles/discussion-editing.css](../../modules/Social/assets/content/styles/discussion-editing.css) |
| `status-comment-list` | [modules/Social/assets/content/styles/discussion-content.css](../../modules/Social/assets/content/styles/discussion-content.css) |
| `status-comment-main` | [modules/Social/assets/content/styles/discussion-content.css](../../modules/Social/assets/content/styles/discussion-content.css), [modules/Social/assets/content/styles/discussion-editing.css](../../modules/Social/assets/content/styles/discussion-editing.css) |
| `status-comment-meta` | [modules/Social/assets/content/styles/discussion-editing.css](../../modules/Social/assets/content/styles/discussion-editing.css) |
| `status-comment-replies` | [modules/Social/assets/content/styles/discussion-editing.css](../../modules/Social/assets/content/styles/discussion-editing.css) |
| `status-comment-submit` | [modules/Social/assets/content/styles/discussion-editing.css](../../modules/Social/assets/content/styles/discussion-editing.css) |
| `status-comments` | [modules/Social/assets/content/styles/discussion-content.css](../../modules/Social/assets/content/styles/discussion-content.css) |
| `status-comments-thread` | [modules/Social/assets/status/styles/status-detail.css](../../modules/Social/assets/status/styles/status-detail.css) |
| `status-compose-actions` | [modules/Social/assets/status/styles/status-editing.css](../../modules/Social/assets/status/styles/status-editing.css) |
| `status-compose-counter` | [modules/Social/assets/status/styles/status-editing.css](../../modules/Social/assets/status/styles/status-editing.css) |
| `status-compose-footer` | [modules/Social/assets/status/styles/status-editing.css](../../modules/Social/assets/status/styles/status-editing.css) |
| `status-compose-main` | [modules/Social/assets/status/styles/status-editing.css](../../modules/Social/assets/status/styles/status-editing.css) |
| `status-compose-row` | [modules/Social/assets/status/styles/status-avatars.css](../../modules/Social/assets/status/styles/status-avatars.css), [modules/Social/assets/status/styles/status-content-mobile.css](../../modules/Social/assets/status/styles/status-content-mobile.css), [modules/Social/assets/status/styles/status-editing.css](../../modules/Social/assets/status/styles/status-editing.css) |
| `status-composer` | [App/Core/Ui/assets/styles/cards-mobile.css](../../App/Core/Ui/assets/styles/cards-mobile.css) |
| `status-editor-counter` | [modules/Social/assets/content/styles/status-editing.css](../../modules/Social/assets/content/styles/status-editing.css) |
| `status-editor-input` | [modules/Social/assets/content/styles/discussion-editing.css](../../modules/Social/assets/content/styles/discussion-editing.css), [modules/Social/assets/content/styles/mobile.css](../../modules/Social/assets/content/styles/mobile.css), [modules/Social/assets/content/styles/status-editing.css](../../modules/Social/assets/content/styles/status-editing.css), [modules/Social/assets/status/styles/status-editing.css](../../modules/Social/assets/status/styles/status-editing.css) |
| `status-editor-meta` | [modules/Social/assets/content/styles/status-editing.css](../../modules/Social/assets/content/styles/status-editing.css), [modules/Social/assets/status/styles/status-editing.css](../../modules/Social/assets/status/styles/status-editing.css) |
| `status-editor-shell` | [modules/Social/assets/content/styles/status-editing.css](../../modules/Social/assets/content/styles/status-editing.css) |
| `status-editor-suggestion` | [modules/Social/assets/content/styles/status-editing.css](../../modules/Social/assets/content/styles/status-editing.css) |
| `status-editor-suggestion-avatar` | [modules/Social/assets/content/styles/status-editing.css](../../modules/Social/assets/content/styles/status-editing.css) |
| `status-editor-suggestion-text` | [modules/Social/assets/content/styles/status-editing.css](../../modules/Social/assets/content/styles/status-editing.css) |
| `status-editor-suggestions` | [modules/Social/assets/content/styles/status-editing.css](../../modules/Social/assets/content/styles/status-editing.css) |
| `status-embed-preview` | [modules/Social/assets/status/styles/embed-preview.css](../../modules/Social/assets/status/styles/embed-preview.css) |
| `status-feed` | [modules/Social/assets/status/styles/home-feed.css](../../modules/Social/assets/status/styles/home-feed.css), [modules/Social/assets/status/styles/status-feed-mobile.css](../../modules/Social/assets/status/styles/status-feed-mobile.css), [modules/Social/assets/status/styles/status-feed.css](../../modules/Social/assets/status/styles/status-feed.css) |
| `status-feed-more` | [modules/Social/assets/status/styles/status-feed.css](../../modules/Social/assets/status/styles/status-feed.css) |
| `status-feed-spacer` | [modules/Social/assets/status/styles/status-feed.css](../../modules/Social/assets/status/styles/status-feed.css) |
| `status-field` | [modules/Social/assets/content/styles/status-editing.css](../../modules/Social/assets/content/styles/status-editing.css) |
| `status-header` | [modules/Social/assets/status/styles/status-header.css](../../modules/Social/assets/status/styles/status-header.css) |
| `status-image` | [modules/Social/assets/content/styles/status-editing.css](../../modules/Social/assets/content/styles/status-editing.css) |
| `status-image-alt-wrap` | [modules/Social/assets/content/styles/status-editing.css](../../modules/Social/assets/content/styles/status-editing.css) |
| `status-image-field` | [modules/Social/assets/content/styles/status-editing.css](../../modules/Social/assets/content/styles/status-editing.css), [modules/Social/assets/status/styles/status-editing.css](../../modules/Social/assets/status/styles/status-editing.css) |
| `status-image-link` | [modules/Social/assets/content/styles/status-editing.css](../../modules/Social/assets/content/styles/status-editing.css) |
| `status-image-picker` | [modules/Social/assets/status/styles/status-editing.css](../../modules/Social/assets/status/styles/status-editing.css) |
| `status-image-preview` | [modules/Social/assets/content/styles/status-editing.css](../../modules/Social/assets/content/styles/status-editing.css), [modules/Social/assets/status/styles/status-editing.css](../../modules/Social/assets/status/styles/status-editing.css) |
| `status-indicator` | [App/Core/Ui/assets/styles/status-indicators.css](../../App/Core/Ui/assets/styles/status-indicators.css) |
| `status-indicator-danger` | [App/Core/Ui/assets/styles/status-indicators.css](../../App/Core/Ui/assets/styles/status-indicators.css) |
| `status-indicator-success` | [App/Core/Ui/assets/styles/status-indicators.css](../../App/Core/Ui/assets/styles/status-indicators.css) |
| `status-indicator-warning` | [App/Core/Ui/assets/styles/status-indicator-warning.css](../../App/Core/Ui/assets/styles/status-indicator-warning.css) |
| `status-inline-link` | [modules/Social/assets/status/styles/status-inline-link.css](../../modules/Social/assets/status/styles/status-inline-link.css) |
| `status-like-icon-filled` | [modules/Social/assets/content/styles/discussion-content.css](../../modules/Social/assets/content/styles/discussion-content.css) |
| `status-like-icon-outline` | [modules/Social/assets/content/styles/discussion-content.css](../../modules/Social/assets/content/styles/discussion-content.css) |
| `status-link-account` | [modules/Social/assets/content/styles/status-content.css](../../modules/Social/assets/content/styles/status-content.css) |
| `status-link-card` | [modules/Social/assets/content/styles/mobile.css](../../modules/Social/assets/content/styles/mobile.css), [modules/Social/assets/content/styles/status-content.css](../../modules/Social/assets/content/styles/status-content.css) |
| `status-link-copy` | [modules/Social/assets/content/styles/status-content.css](../../modules/Social/assets/content/styles/status-content.css) |
| `status-link-fallback-icon` | [modules/Social/assets/content/styles/status-content.css](../../modules/Social/assets/content/styles/status-content.css) |
| `status-link-icon` | [modules/Social/assets/content/styles/status-content.css](../../modules/Social/assets/content/styles/status-content.css) |
| `status-link-image` | [modules/Social/assets/content/styles/status-content.css](../../modules/Social/assets/content/styles/status-content.css) |
| `status-link-media` | [modules/Social/assets/content/styles/mobile.css](../../modules/Social/assets/content/styles/mobile.css), [modules/Social/assets/content/styles/status-content.css](../../modules/Social/assets/content/styles/status-content.css) |
| `status-link-provider` | [modules/Social/assets/content/styles/status-content.css](../../modules/Social/assets/content/styles/status-content.css) |
| `status-manage` | [modules/Social/assets/content/styles/status-content.css](../../modules/Social/assets/content/styles/status-content.css) |
| `status-manage-icon` | [modules/Social/assets/content/styles/status-content.css](../../modules/Social/assets/content/styles/status-content.css) |
| `status-manage-menu` | [modules/Social/assets/status/styles/status-menu.css](../../modules/Social/assets/status/styles/status-menu.css) |
| `status-manage-top` | [modules/Social/assets/content/styles/status-content.css](../../modules/Social/assets/content/styles/status-content.css) |
| `status-modal-form` | [modules/Social/assets/status/styles/status-editing.css](../../modules/Social/assets/status/styles/status-editing.css) |
| `status-post-modal-content` | [modules/Social/assets/status/styles/status-detail.css](../../modules/Social/assets/status/styles/status-detail.css) |
| `status-reaction` | [modules/Social/assets/content/styles/discussion-content.css](../../modules/Social/assets/content/styles/discussion-content.css), [modules/Social/assets/content/styles/status-content.css](../../modules/Social/assets/content/styles/status-content.css) |
| `status-reactions` | [modules/Social/assets/content/styles/status-content.css](../../modules/Social/assets/content/styles/status-content.css) |
| `status-reply-details` | [modules/Social/assets/content/styles/discussion-editing.css](../../modules/Social/assets/content/styles/discussion-editing.css) |
| `status-reply-form-container` | [modules/Social/assets/content/styles/discussion-editing.css](../../modules/Social/assets/content/styles/discussion-editing.css) |
| `status-social-link` | [modules/Social/assets/content/styles/status-content.css](../../modules/Social/assets/content/styles/status-content.css) |
| `status-tags` | [modules/Social/assets/content/styles/status-text.css](../../modules/Social/assets/content/styles/status-text.css) |
| `status-tags-overflow` | [modules/Social/assets/content/styles/status-text.css](../../modules/Social/assets/content/styles/status-text.css) |
| `status-textarea` | [modules/Social/assets/content/styles/status-editing.css](../../modules/Social/assets/content/styles/status-editing.css) |
| `status-time-button` | [modules/Social/assets/status/styles/status-detail.css](../../modules/Social/assets/status/styles/status-detail.css) |
| `status-translation` | [modules/Social/assets/content/styles/status-text.css](../../modules/Social/assets/content/styles/status-text.css) |
| `status-translation-link` | [modules/Social/assets/content/styles/status-text.css](../../modules/Social/assets/content/styles/status-text.css) |
| `status-translation-output` | [modules/Social/assets/content/styles/status-text.css](../../modules/Social/assets/content/styles/status-text.css) |
| `status-video-card` | [modules/Social/assets/content/styles/status-content.css](../../modules/Social/assets/content/styles/status-content.css) |
| `status-video-copy` | [modules/Social/assets/content/styles/status-content.css](../../modules/Social/assets/content/styles/status-content.css) |
| `status-video-frame` | [modules/Social/assets/content/styles/status-content.css](../../modules/Social/assets/content/styles/status-content.css) |
| `status-video-placeholder` | [modules/Social/assets/content/styles/status-content.css](../../modules/Social/assets/content/styles/status-content.css) |
| `status-video-play` | [modules/Social/assets/content/styles/status-content.css](../../modules/Social/assets/content/styles/status-content.css) |
| `status-video-provider` | [modules/Social/assets/content/styles/status-content.css](../../modules/Social/assets/content/styles/status-content.css) |
| `status-video-source` | [modules/Social/assets/content/styles/status-content.css](../../modules/Social/assets/content/styles/status-content.css) |
| `status-video-thumb` | [modules/Social/assets/content/styles/status-content.css](../../modules/Social/assets/content/styles/status-content.css) |
| `switcher` | [App/Core/Ui/assets/styles/switcher.css](../../App/Core/Ui/assets/styles/switcher.css) |
| `tab` | [App/Core/Ui/assets/styles/tabs.css](../../App/Core/Ui/assets/styles/tabs.css) |
| `table` | [App/Core/Ui/assets/admin/styles/admin-shell-desktop.css](../../App/Core/Ui/assets/admin/styles/admin-shell-desktop.css), [App/Core/Ui/assets/styles/table-identity.css](../../App/Core/Ui/assets/styles/table-identity.css), [App/Core/Ui/assets/styles/tables-mobile.css](../../App/Core/Ui/assets/styles/tables-mobile.css), [App/Core/Ui/assets/styles/tables.css](../../App/Core/Ui/assets/styles/tables.css) |
| `table-actions` | [App/Core/Ui/assets/styles/table-identity.css](../../App/Core/Ui/assets/styles/table-identity.css) |
| `table-actions-cell` | [App/Core/Ui/assets/styles/table-identity.css](../../App/Core/Ui/assets/styles/table-identity.css), [App/Core/Ui/assets/styles/tables.css](../../App/Core/Ui/assets/styles/tables.css) |
| `table-identity-body` | [App/Core/Ui/assets/styles/table-identity.css](../../App/Core/Ui/assets/styles/table-identity.css) |
| `table-layout` | [App/Core/Ui/assets/styles/cards-mobile.css](../../App/Core/Ui/assets/styles/cards-mobile.css), [App/Core/Ui/assets/styles/tables.css](../../App/Core/Ui/assets/styles/tables.css) |
| `table-meta` | [App/Core/Ui/assets/styles/table-identity.css](../../App/Core/Ui/assets/styles/table-identity.css) |
| `table-primary` | [App/Core/Ui/assets/styles/table-identity.css](../../App/Core/Ui/assets/styles/table-identity.css) |
| `table-row-inactive` | [App/Core/Ui/assets/styles/tables.css](../../App/Core/Ui/assets/styles/tables.css) |
| `table-sort` | [App/Core/Ui/assets/admin/styles/admin-lists.css](../../App/Core/Ui/assets/admin/styles/admin-lists.css) |
| `table-sort-indicator` | [App/Core/Ui/assets/admin/styles/admin-lists.css](../../App/Core/Ui/assets/admin/styles/admin-lists.css) |
| `table-text` | [App/Core/Ui/assets/styles/table-identity.css](../../App/Core/Ui/assets/styles/table-identity.css) |
| `table-text-url` | [App/Core/Ui/assets/styles/table-identity.css](../../App/Core/Ui/assets/styles/table-identity.css) |
| `table-wrap` | [App/Core/Ui/assets/admin/styles/admin-shell-desktop.css](../../App/Core/Ui/assets/admin/styles/admin-shell-desktop.css), [App/Core/Ui/assets/styles/tables.css](../../App/Core/Ui/assets/styles/tables.css) |
| `tabs` | [App/Core/Ui/assets/styles/modal-layout.css](../../App/Core/Ui/assets/styles/modal-layout.css), [App/Core/Ui/assets/styles/tabs.css](../../App/Core/Ui/assets/styles/tabs.css) |
| `tag-link` | [modules/Social/assets/content/styles/status-text.css](../../modules/Social/assets/content/styles/status-text.css) |
| `text-2xl` | [App/Core/Ui/assets/styles/buttons.css](../../App/Core/Ui/assets/styles/buttons.css) |
| `text-base` | [App/Core/Ui/assets/styles/buttons.css](../../App/Core/Ui/assets/styles/buttons.css) |
| `text-danger` | [App/Core/Ui/assets/styles/buttons.css](../../App/Core/Ui/assets/styles/buttons.css), [App/Core/Ui/assets/styles/table-identity.css](../../App/Core/Ui/assets/styles/table-identity.css) |
| `text-lg` | [App/Core/Ui/assets/styles/buttons.css](../../App/Core/Ui/assets/styles/buttons.css) |
| `text-muted` | [App/Core/Ui/assets/styles/buttons.css](../../App/Core/Ui/assets/styles/buttons.css) |
| `text-primary` | [App/Core/Ui/assets/styles/buttons.css](../../App/Core/Ui/assets/styles/buttons.css) |
| `text-xl` | [App/Core/Ui/assets/styles/buttons.css](../../App/Core/Ui/assets/styles/buttons.css) |
| `textarea` | [App/Core/Ui/assets/styles/fields.css](../../App/Core/Ui/assets/styles/fields.css) |
| `toast` | [App/Core/Ui/assets/styles/alerts.css](../../App/Core/Ui/assets/styles/alerts.css), [App/Core/Ui/assets/styles/toasts.css](../../App/Core/Ui/assets/styles/toasts.css) |
| `toast-body` | [App/Core/Ui/assets/styles/toasts.css](../../App/Core/Ui/assets/styles/toasts.css) |
| `toast-close` | [App/Core/Ui/assets/styles/toasts.css](../../App/Core/Ui/assets/styles/toasts.css) |
| `toast-danger` | [App/Core/Ui/assets/styles/alerts.css](../../App/Core/Ui/assets/styles/alerts.css) |
| `toast-info` | [App/Core/Ui/assets/styles/alerts.css](../../App/Core/Ui/assets/styles/alerts.css) |
| `toast-stack` | [App/Core/Ui/assets/styles/toasts.css](../../App/Core/Ui/assets/styles/toasts.css) |
| `toast-success` | [App/Core/Ui/assets/styles/alerts.css](../../App/Core/Ui/assets/styles/alerts.css) |
| `toast-warning` | [App/Core/Ui/assets/styles/alerts.css](../../App/Core/Ui/assets/styles/alerts.css) |
| `tooltip` | [App/Core/Ui/assets/styles/tooltip.css](../../App/Core/Ui/assets/styles/tooltip.css) |
| `topic-list` | [modules/Social/assets/site/styles/sidebar-lists.css](../../modules/Social/assets/site/styles/sidebar-lists.css) |
| `topic-name` | [modules/Social/assets/site/styles/sidebar-lists.css](../../modules/Social/assets/site/styles/sidebar-lists.css) |
| `user-menu` | [App/Core/Identity/assets/styles/user-menu.css](../../App/Core/Identity/assets/styles/user-menu.css) |
| `user-menu-identity` | [App/Core/Identity/assets/styles/user-menu.css](../../App/Core/Identity/assets/styles/user-menu.css) |
| `user-menu-popover` | [App/Core/Identity/assets/styles/user-menu.css](../../App/Core/Identity/assets/styles/user-menu.css) |
| `user-menu-theme` | [App/Core/Identity/assets/styles/user-menu.css](../../App/Core/Identity/assets/styles/user-menu.css) |
| `user-menu-trigger` | [App/Core/Identity/assets/styles/user-menu.css](../../App/Core/Identity/assets/styles/user-menu.css) |
| `xl` | [App/Core/Ui/assets/styles/avatar-sizes.css](../../App/Core/Ui/assets/styles/avatar-sizes.css) |
