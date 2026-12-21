## My system: RutaDocs: Office Document Routing

**Developer:** Jhomar Sohn Melon (BSIT-3E)

### The problem 

At the Sta. Lumina Municipal Hall, records officers and office staff have difficulty tracking letters and requests as they move from one office to another. Sometimes, employees do not know where a document is currently located when someone asks for an update. RutaDocs will help solve this problem by recording every document movement and allowing authorized users to check its current location and routing history.

### Roles

| Role | What they can do |
| --- | --- |
| Records Officer | Register incoming documents, manage document records, manage offices, and monitor routing logs. |
| Office Staff | View documents assigned to their office, receive documents, and forward them to another office. |

### Resources (my database tables)

| Resource | Fields |
| --- | --- |
| Documents | id, tracking_number, title, sender, received_date, current_office_id, status |
| Offices | id, office_name, location, contact_number |
| Routing Logs | id, document_id, from_office_id, to_office_id, received_at, forwarded_at |

### Key feature

RutaDocs will display the complete routing history of each document and calculate how many days it has stayed in every office. The PHP API will check the user's role and verify that the document is assigned to their office before allowing them to receive or forward it, so users cannot bypass these rules by accessing the API directly.

### Rules (who can do what)

- Only the Records Officer can register incoming documents into the system.
- Office Staff can only receive documents that are currently addressed to their own office.
- Office Staff can only forward documents that are currently assigned to their office.
- Every document movement must be recorded in the routing logs.
- Users can only access features and perform actions allowed by their assigned roles.