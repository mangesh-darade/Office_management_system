# Module 10 — Administration

## What is this module for?

System settings, permissions, email, holidays, attendance manage (admin), activity log, and database tools.

![Animated overview — Administration](videos/10-admin/settings-tour-voiced.webm)


---

## System settings

**Purpose:** Company info, attendance rules, leave, security, AI keys.

**Menu:** Settings → System Settings

![Video — System settings](videos/10-admin/settings-tour-voiced.webm)


![View list — System settings](images/10-admin/settings.png)


### Edit (update existing)

**Steps:**

1. Change tab → edit values → Save.

---

## Permissions

**Purpose:** Tick which modules each role can access. Office Meals has six Screen permissions (My Orders, Meal Calendar, Meal Provider, Meal Settings, Meal History, All meal orders) under the Office Meals group — unchecked roles lose sidebar and screen access.

**Menu:** Settings → Permission Manager

![View list — Permissions](images/10-admin/permissions.png)


### Edit (update existing)

**Steps:**

1. Expand module group (e.g. Office Meals).
2. Tick Screen permissions per role.
3. Save — meals access follows Permission Manager strictly (no Super Admin bypass for Office Meals).

---

## Email settings

**Purpose:** SMTP for leave, task, and reminder emails.

**Menu:** Settings → Email Settings

![View list — Email settings](images/10-admin/email-settings.png)


### Edit (update existing)

**Steps:**

1. Update SMTP → Test email → Save.

---

## Activity log

**Purpose:** Audit who did what and when.

**Menu:** Activity

![View list — Activity log](images/10-admin/activity.png)


---

## Holidays

**Purpose:** Company holidays for attendance reports.

**Menu:** Settings → Holidays

![View list — Holidays](images/10-admin/holidays.png)


### Add (create new)

![Add screen — Holidays](images/10-admin/holidays-add.png)



### Edit (update existing)

![Edit screen — Holidays](images/10-admin/holidays-edit.png)



### Delete / remove

**How:**

1. Delete holiday from list.

---

## Attendance Manage

**Purpose:** Admin manually adds or corrects attendance (check-in, check-out, status) for any employee — bypasses holiday punch block.

**Menu:** Settings → Attendance Manage (admin only)

**Who can use:** Users in the admin group (`is_admin_group()`).

**Steps:**

1. Open list → filter by employee or date if needed.
2. **Add:** Create → pick user, date, check-in/out, status, notes → Save.
3. **Edit:** Open record → update times/status → Save.

**Note:** Staff daily punch remains on **User Management → Attendance → Mark Attendance** or self punch at `/attendance/create`.

---

## Leave types

**Purpose:** Casual, sick, and other leave categories.

**Menu:** Settings → Leave Types

![View list — Leave types](images/10-admin/leave-types.png)


### Add (create new)

![Add screen — Leave types](images/10-admin/leave-types-add.png)



### Edit (update existing)

![Edit screen — Leave types](images/10-admin/leave-types-edit.png)



### Delete / remove

**How:**

1. Soft delete; restore from Show Deleted.

---

## API integrations

**Purpose:** Store Meta WhatsApp, SendGrid, Azure, and other API keys.

**Menu:** Settings → API Integrations

![View list — API integrations](images/10-admin/api-integrations.png)


### Add (create new)

![Add screen — API integrations](images/10-admin/api-integrations-add.png)



### Edit (update existing)

![Edit screen — API integrations](images/10-admin/api-integrations-edit.png)



### Delete / remove

**How:**

1. Delete integration from list.

---

## Database manager

**Purpose:** Schema tools and saved queries — use with care.

**Menu:** DB (superadmin)

![View list — Database manager](images/10-admin/db.png)


---

## Super Admin

**Purpose:** Elevated system tools.

**Menu:** Super Admin

![View list — Super Admin](images/10-admin/superadmin.png)


---

**Next module:** [11 — Engagement & Rewards](11-engagement-rewards.md)

---

## Master MCP

**Purpose:** Connect AI tools (MCP) to master data, people and project work. Create or revoke the write and read tokens, see the endpoint, set the service user and log retention, and read the audit log (IP, token, tool, result).

**Menu:** Settings → Master MCP

### Delete / remove

**How:**

1. Open Settings → Master MCP.
2. Create (or Regenerate) a token. Copy it at once; it is shown only once.
3. Revoke a token to stop a client at once.
4. Use the audit log filters (module, result, IP) to see who called what.
