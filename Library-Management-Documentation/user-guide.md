# User Guide — BookShelf Library Management System

## 1. Guide for Library Members

### Registering and Signing In
1. Click **Member Register** in the top navigation bar (`register.php`).
2. Fill in your full name, email address, Student/Member ID, optional phone/department, and a password (minimum 8 characters).
3. After registering, click **Sign In** (`login.php`) using your email and password.

### Searching and Browsing Books
1. Open **Browse Books** (`catalog.php`).
2. Enter keywords for title, author, or ISBN, optionally choose a subject category or check **Available only**, and click **Filter**.
3. Click **View Copies** on any book to inspect its shelf location and the status of each physical copy (`book-details.php`).

### Placing a Reservation
- When a book has **0 available copies**, signed-in members see a **Place Reservation** button on the book's details page.
- Click **Place Reservation** and confirm in the prompt.
- Track your reservations under **Reservations** (`member/reservations.php`). Once staff mark your reservation **Ready for Collection**, pick up the held copy at the desk before the expiration date shown.

### Viewing Loans, Renewing Books, and Checking Fines
- Open **My Loans** (`member/loans.php`) to view active due dates, accrued overdue warnings, and past borrowing history.
- If a loan is eligible (not overdue, under the renewal limit, no unpaid fines, and no pending reservation queue on that book), click **Renew** to extend the due date.
- Open **Fines** (`member/fines.php`) to view unpaid balances and payment history. Fines are paid in person at the library desk.
- Open **My Profile** (under your name menu) to update your contact details or change your password.

---

## 2. Guide for Librarians

### Staff Dashboard
- After signing in, librarians land on `staff/dashboard.php`, showing active titles, available copies, active/overdue loans, open reservations, unpaid fines, and quick alerts.

### Managing Books and Physical Copies
1. Go to **Books** (`staff/books.php`) to add new titles, edit existing details, add new categories, or deactivate retired titles.
2. Click **Copies** beside any book to open `staff/book-copies.php`, where you can add physical copies with unique accession numbers and update copy condition (`good`, `fair`, `damaged`) or availability (`available`, `maintenance`, `retired`).

### Managing Members
- Go to **Members** (`staff/members.php`) to register members in person, edit member details/reset passwords, or suspend/reactivate accounts.

### Circulation Desk (Issuing, Returning, Renewing)
1. Go to **Circulation** (`staff/loans.php`).
2. **To Issue a Book**: Select an active member and an available physical copy, add an optional note, and click **Issue**. The due date is calculated automatically from library rules.
3. **To Record a Return**: Locate the loan in the table, select the returned physical condition (`Good`, `Fair`, or `Damaged`), and click **Return**. If the book is overdue, BookShelf automatically calculates and records an unpaid fine.
4. **To Renew**: Click **Renew** beside an eligible active loan.

### Managing Reservations & Fines
- **Reservations (`staff/reservations.php`)**: When a copy becomes available for a `pending` reservation, select the copy from the dropdown and click **Mark Ready**. When the member arrives to collect it, click **Issue to Member**.
- **Fines (`staff/fines.php`)**: Filter by **Unpaid**, collect payment at the desk, and click **Mark Paid** (or **Waive** if authorized).
- **Reports (`staff/reports.php`)**: View overdue loans, most borrowed books, and inventory counts by category, or click **Print Report**.

---

## 3. Guide for Administrators

Administrators have access to every Librarian feature plus the **Admin** dropdown menu:

1. **Librarian Accounts (`admin/librarians.php`)**: Create new librarian accounts, edit details, reset passwords, or suspend/reactivate staff access.
2. **Library Rules & Settings (`admin/settings.php`)**: Configure the library name, standard loan length (days), maximum active loans per member, renewal limit, overdue fine per day, and reservation hold period.
3. **Audit Log (`admin/audit-log.php`)**: Review a chronological trail of logins, account updates, book/copy changes, circulation transactions, fine settlements, and rule updates.
