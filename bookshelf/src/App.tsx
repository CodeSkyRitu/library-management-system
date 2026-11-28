import {BookOpen, FolderTree, FileText, Database, ShieldCheck} from 'lucide-react';

export default function App() {
  const appSections = [
    {
      title: 'Application Project Folder',
      path: 'Library-Management-System/',
      summary: 'Complete offline-ready PHP 8 + MySQL + Bootstrap 5 + HTML/CSS/JS application for XAMPP.',
      items: [
        'database/library_management.sql (10-table schema + sample demo books)',
        'config/database.php & config/app.php (XAMPP PDO settings, sessions, CSRF)',
        'setup.php, login.php, register.php, profile.php, catalog.php, book-details.php',
        'member/ (dashboard, loans & renewals, reservations, fines)',
        'staff/ (dashboard, books, book-copies, members, loans, reservations, fines, reports)',
        'admin/ (librarians, settings, audit-log)',
      ],
    },
    {
      title: 'Course Documentation Folder',
      path: 'Library-Management-Documentation/',
      summary: 'Ten editable Markdown course deliverables kept cleanly outside the application folder.',
      items: [
        'project-overview.md, requirements.md, system-design.md',
        'database-design.md & diagrams.md (Mermaid ER, Use Case, Context, Level-1 DFD)',
        'test-plan.md, user-guide.md, local-setup.md',
        'presentation-outline.md & team-work-plan.md',
      ],
    },
  ];

  return (
    <div className="min-h-screen bg-slate-50 text-slate-900">
      <header className="border-b border-slate-200 bg-[#1b365d] text-white">
        <div className="mx-auto flex max-w-5xl items-center justify-between px-6 py-4">
          <div className="flex items-center gap-2.5">
            <BookOpen className="h-5 w-5" aria-hidden="true" />
            <span className="text-lg font-semibold tracking-tight">BookShelf</span>
          </div>
          <span className="text-sm text-slate-200">PHP + MySQL + Bootstrap (XAMPP)</span>
        </div>
      </header>

      <main className="mx-auto max-w-5xl px-6 py-10">
        <div className="mb-8">
          <h1 className="text-3xl font-bold tracking-tight text-slate-900">
            BookShelf Library Management System
          </h1>
          <p className="mt-2 max-w-3xl text-slate-600">
            This workspace contains the complete PHP/MySQL XAMPP application in{' '}
            <code className="rounded bg-slate-200/70 px-1.5 py-0.5 text-sm">Library-Management-System/</code>{' '}
            and all course documentation in{' '}
            <code className="rounded bg-slate-200/70 px-1.5 py-0.5 text-sm">Library-Management-Documentation/</code>.
          </p>
        </div>

        <div className="grid gap-6 md:grid-cols-2">
          {appSections.map((section) => (
            <section key={section.path} className="rounded-lg border border-slate-200 bg-white p-6">
              <div className="mb-2 flex items-center gap-2 text-[#1b365d]">
                <FolderTree className="h-5 w-5" aria-hidden="true" />
                <h2 className="text-lg font-semibold">{section.title}</h2>
              </div>
              <p className="mb-4 text-sm text-slate-600">{section.summary}</p>
              <ul className="space-y-2 text-sm text-slate-700">
                {section.items.map((item) => (
                  <li key={item} className="flex items-start gap-2">
                    <FileText className="mt-0.5 h-4 w-4 shrink-0 text-slate-400" aria-hidden="true" />
                    <span>{item}</span>
                  </li>
                ))}
              </ul>
            </section>
          ))}
        </div>

        <section className="mt-8 rounded-lg border border-slate-200 bg-white p-6">
          <div className="mb-3 flex items-center gap-2 text-[#1b365d]">
            <Database className="h-5 w-5" aria-hidden="true" />
            <h2 className="text-lg font-semibold">Quick XAMPP Local Run Steps</h2>
          </div>
          <ol className="list-decimal space-y-1.5 pl-5 text-sm text-slate-700">
            <li>Copy <code>Library-Management-System</code> to <code>C:\xampp\htdocs\Library-Management-System</code>.</li>
            <li>Start <strong>Apache</strong> and <strong>MySQL</strong> in the XAMPP Control Panel.</li>
            <li>Open <code>http://localhost/phpmyadmin</code> and import <code>database/library_management.sql</code>.</li>
            <li>Open <code>http://localhost/Library-Management-System</code> and complete the one-time first-run administrator setup.</li>
          </ol>
          <div className="mt-4 flex items-center gap-2 text-xs text-slate-500">
            <ShieldCheck className="h-4 w-4 text-emerald-700" aria-hidden="true" />
            <span>Prepared PDO statements, password_hash(), session RBAC guards, and CSRF protection enabled.</span>
          </div>
        </section>
      </main>
    </div>
  );
}
