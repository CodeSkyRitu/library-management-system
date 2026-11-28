# System Diagrams — BookShelf

## 1. Use Case Diagram

```mermaid
flowchart LR
    Guest([Guest / Visitor])
    Member([Member])
    Librarian([Librarian])
    Admin([Administrator])

    subgraph BookShelf["BookShelf Library Management System"]
        UC1["First-Run Admin Setup"]
        UC2["Register & Sign In"]
        UC3["Search & Browse Catalogue"]
        UC4["View Book Details & Copy Availability"]
        UC5["Update Profile & Password"]
        UC6["Place / Cancel Reservation"]
        UC7["View Loans, History & Fines"]
        UC8["Renew Eligible Loan"]
        UC9["Manage Books & Physical Copies"]
        UC10["Register / Edit / Suspend Members"]
        UC11["Issue, Return & Renew Books"]
        UC12["Manage Reservations & Ready Holds"]
        UC13["Review & Update Fine Payments"]
        UC14["View Overdue & Usage Reports"]
        UC15["Create & Manage Librarian Accounts"]
        UC16["Configure Library Rules"]
        UC17["View Audit Log"]
    end

    Guest --- UC1
    Guest --- UC2
    Guest --- UC3
    Guest --- UC4

    Member --- UC3
    Member --- UC4
    Member --- UC5
    Member --- UC6
    Member --- UC7
    Member --- UC8

    Librarian --- UC3
    Librarian --- UC5
    Librarian --- UC9
    Librarian --- UC10
    Librarian --- UC11
    Librarian --- UC12
    Librarian --- UC13
    Librarian --- UC14

    Admin -->|inherits| Librarian
    Admin --- UC15
    Admin --- UC16
    Admin --- UC17
```

## 2. Context Diagram (Level 0 Data Flow Diagram)

```mermaid
flowchart TB
    Member["Library Member"]
    Librarian["Librarian"]
    Admin["Administrator"]

    System(("0. BookShelf\nLibrary Management\nSystem"))

    Member -->|"Registration, Search queries,\nReservation requests, Renewals"| System
    System -->|"Catalogue results, Loan & due dates,\nReservation status, Fine balances"| Member

    Librarian -->|"Book & copy updates, Member updates,\nIssue/Return/Fine actions"| System
    System -->|"Dashboard alerts, Circulation receipts,\nOverdue & usage reports"| Librarian

    Admin -->|"Initial setup, Librarian accounts,\nLibrary rule settings"| System
    System -->|"Audit logs, Configuration confirmation,\nStaff & system reports"| Admin
```

## 3. Level 1 Data Flow Diagram (DFD)

```mermaid
flowchart LR
    Member(["Member"])
    Librarian(["Librarian"])
    Admin(["Administrator"])

    P1["1.0\nAuthentication &\nAccount Management"]
    P2["2.0\nCatalogue & Copy\nManagement"]
    P3["3.0\nCirculation\n(Issue / Return / Renew)"]
    P4["4.0\nReservation\nManagement"]
    P5["5.0\nFines &\nReporting"]
    P6["6.0\nSystem Rules &\nAudit Logging"]

    D1[("D1: users & roles")]
    D2[("D2: books, categories,\nbook_copies")]
    D3[("D3: loans")]
    D4[("D4: reservations")]
    D5[("D5: fines")]
    D6[("D6: library_settings &\naudit_logs")]

    Member <-->|"Credentials, profile"| P1
    Librarian <-->|"Member accounts"| P1
    Admin <-->|"Initial admin, librarian accounts"| P1
    P1 <--> D1

    Member -->|"Search query"| P2
    Librarian -->|"Add/edit books & copies"| P2
    P2 <--> D2

    Librarian -->|"Issue / return / renew"| P3
    Member -->|"Self-renewal request"| P3
    P3 <--> D2
    P3 <--> D3
    P3 -->|"Check limits & rules"| D6

    Member -->|"Reserve / cancel"| P4
    Librarian -->|"Mark ready / fulfill"| P4
    P4 <--> D2
    P4 <--> D4
    P4 -->|"Create loan on fulfill"| D3

    P3 -->|"Assess overdue fine"| D5
    Librarian -->|"Mark paid / waived, view reports"| P5
    Member -->|"View fines"| P5
    P5 <--> D3
    P5 <--> D5

    Admin -->|"Update rules, view logs"| P6
    P1 -->|"Log auth events"| P6
    P3 -->|"Log circulation"| P6
    P6 <--> D6
```
