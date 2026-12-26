#### 4. Mandatory artefact form — filled example

One bounded context (`Contacts`) with the aggregates Contact and Organization. The rule for the table is §4 of the index.

| Model element | BC · aggregate | Jardis capability (tool · setting) | Used / deliberately not used (reason) |
|---|---|---|---|
| E-mail and phone of an organization | Contacts · Organization | schema column convention `email`, `phone` → `Email`, `Phone` validators | used — no code |
| Role of a contact at an organization | Contacts · Contact | value list `ContactOrganizationRole` bound to the child column → `ContainOneOf`, 400 `invalid`, closed OpenAPI enum | used — no code |
| Assign / remove a contact ↔ organization | Contacts · Contact | aggregate: child `erm: many` `contactOrganization` → `AddContactOrganization` / `RemoveContactOrganization`, exposed as two processes (`accepts: ["Contact.AddContactOrganization"]`) | used — not "remove by PUT" |
| Contact list filtered by organization | Contacts · Contact | query `contactList`: left join on the child + optional parameter `organizationNumber` | used; check `total` with `probe_query` |
| Organization (same BC) must exist when assigned | Contacts · Contact | closure `OrganizationExists` (reads `organizationList`, `limit: 1`, `total > 0`), wrapper bound to `Contact`/`AddContactOrganization` chain | closure — not available declaratively (no foreign-aggregate reference field) |
| Organization with contacts must not be deleted | Contacts · Organization | closure `OrganizationHasNoContacts` bound to `RemoveOrganization` | closure — not available declaratively (no configurable cascade/restrict) |
