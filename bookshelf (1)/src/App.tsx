import {BookOpen, FolderTree, FileText, Database, ShieldCheck, CheckCircle2} from 'lucide-react';
import {BookShelfXamppGuide} from './components/BookShelfXamppGuide';

export default function App() {
  const departments = ['LAW', 'BBA', 'CSE', 'EEE', 'Sociology', 'English'];

  return (
    <div className="min-h-screen bg-slate-50 text-slate-900">
      <header className="border-b border-[#132744] bg-[#1b365d] text-white">
        <div className="mx-auto flex max-w-5xl items-center justify-between px-6 py-4">
          <div className="flex items-center gap-2.5">
            <BookOpen className="h-5 w-5" aria-hidden="true" />
            <span className="text-lg font-semibold tracking-tight">BookShelf</span>
          </div>
          <span className="text-sm text-slate-200">PHP + MySQL + Bootstrap (XAMPP)</span>
        </div>
      </header>

      <main className="mx-auto max-w-5xl space-y-6 px-6 py-8">
        <section className="rounded-xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-950">
          <div className="flex items-start gap-3">
            <CheckCircle2 className="mt-0.5 h-5 w-5 shrink-0 text-amber-700" aria-hidden="true" />
            <div>
              <h2 className="font-semibold">Where is the Frontend &amp; How to Open It Locally?</h2>
              <p className="mt-1 text-amber-900">
                The complete frontend and backend live inside the{' '}
                <code className="rounded bg-amber-100 px-1.5 py-0.5 font-semibold">Library-Management-System/</code>{' '}
                folder (for example, <code className="rounded bg-amber-100 px-1.5 py-0.5">index.php</code>,{' '}
                <code className="rounded bg-amber-100 px-1.5 py-0.5">catalog.php</code>,{' '}
                <code className="rounded bg-amber-100 px-1.5 py-0.5">login.php</code>). Copy{' '}
                <strong>only</strong> the <code className="rounded bg-amber-100 px-1.5 py-0.5">Library-Management-System</code>{' '}
                folder to <code className="rounded bg-amber-100 px-1.5 py-0.5">C:\xampp\htdocs\Library-Management-System</code>,
                then open <code className="rounded bg-amber-100 px-1.5 py-0.5">http://localhost/Library-Management-System</code>{' '}
                — no <code>npm</code> or Node.js required.
              </p>
            </div>
          </div>
        </section>

        <section className="rounded-xl border border-slate-200 bg-white p-6">
          <div className="mb-3 flex items-center gap-2 text-[#1b365d]">
            <FolderTree className="h-5 w-5" aria-hidden="true" />
            <h2 className="text-lg font-semibold">Academic Departments &amp; Demo Catalogue (30 Books)</h2>
          </div>
          <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-6">
            {departments.map((dept) => (
              <div
                key={dept}
                className="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-center"
              >
                <div className="font-bold text-[#1b365d]">{dept}</div>
                <div className="text-xs text-slate-500">5 Titles</div>
              </div>
            ))}
          </div>
          <div className="mt-4 flex flex-wrap gap-4 text-xs text-slate-600">
            <span className="inline-flex items-center gap-1.5">
              <FileText className="h-4 w-4 text-slate-400" aria-hidden="true" />
              Student, Teacher &amp; Staff/Admin Login Tabs
            </span>
            <span className="inline-flex items-center gap-1.5">
              <Database className="h-4 w-4 text-slate-400" aria-hidden="true" />
              11-Table MySQL Schema + Auto-Migration
            </span>
            <span className="inline-flex items-center gap-1.5">
              <ShieldCheck className="h-4 w-4 text-emerald-700" aria-hidden="true" />
              No npm / No Cloud Services Required
            </span>
          </div>
        </section>

        <BookShelfXamppGuide />
      </main>
    </div>
  );
}
