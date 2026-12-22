import { useEffect, useMemo, useState } from "react";
import "./extra.css";

async function api(path, method = "GET", body) {
  const res = await fetch(`/api/${path}`, {
    method,
    credentials: "same-origin",
    headers: body ? { "Content-Type": "application/json" } : undefined,
    body: body ? JSON.stringify(body) : undefined,
  });
  const data = await res.json().catch(() => { throw new Error("Cannot reach the RutaDocs API. Check Apache and the API path."); });
  if (!res.ok) throw new Error(data.error || "Something went wrong.");
  return data;
}

const fmt = (s) =>
  s ? new Date(s.replace(" ", "T")).toLocaleString("en-PH", { dateStyle: "medium", timeStyle: "short" }) : "—";
const toInput = (s) => (s ? s.replace(" ", "T").slice(0, 19) : "");
const STATUS = { in_transit: "In transit", received: "Received" };
const PAGE_SIZE = 20;

function Modal({ title, onClose, children }) {
  return (
    <div className="backdrop" onMouseDown={(e) => e.target === e.currentTarget && onClose()}>
      <div className="modal" role="dialog" aria-modal="true" aria-label={title}>
        <div className="modal-head">
          <h2>{title}</h2>
          <button className="btn ghost" onClick={onClose} aria-label="Close">Close</button>
        </div>
        {children}
      </div>
    </div>
  );
}

function Login({ onLogin }) {
  const [username, setUsername] = useState("");
  const [password, setPassword] = useState("");
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);

  async function submit(e) {
    e.preventDefault();
    setBusy(true);
    setError("");
    try {
      const d = await api("login.php", "POST", { username, password });
      onLogin(d.user);
    } catch (err) {
      setError(err.message);
    }
    setBusy(false);
  }

  return (
    <main className="login-wrap">
      <section className="login-brand">
        <h1>RutaDocs</h1>
        <p>Office document routing for the Sta. Lumina Municipal Hall. Know which desk a document is on, and how long it stayed at each one.</p>
      </section>
      <form className="login-card" onSubmit={submit}>
        <h2>Sign in</h2>
        {error && <div className="alert error" role="alert">{error}</div>}
        <label>Username
          <input value={username} onChange={(e) => setUsername(e.target.value)} autoComplete="username" autoFocus required />
        </label>
        <label>Password
          <input type="password" value={password} onChange={(e) => setPassword(e.target.value)} autoComplete="current-password" required />
        </label>
        <button className="btn primary" disabled={busy}>{busy ? "Signing in…" : "Sign in"}</button>
      </form>
    </main>
  );
}

function History({ doc, onClose }) {
  const [rows, setRows] = useState(null);
  const [error, setError] = useState("");
  useEffect(() => {
    api(`routing.php?document_id=${doc.id}`).then((d) => setRows(d.history)).catch((e) => setError(e.message));
  }, [doc.id]);
  return (
    <Modal title={`History: ${doc.tracking_number}`} onClose={onClose}>
      <p className="muted">{doc.title}</p>
      {error && <div className="alert error">{error}</div>}
      {!rows && !error && <p className="muted">Loading…</p>}
      {rows && (
        <ol className="timeline">
          {rows.map((r) => (
            <li key={r.id} className={r.received_at ? "" : "pending"}>
              <strong>{r.to_office}</strong>
              <span className="muted">{r.from_office ? `Forwarded from ${r.from_office}` : "Registered here"}</span>
              <span>Received: {fmt(r.received_at)}</span>
              {r.days_in_office !== null && <span className="days">{r.days_in_office < 1 ? "Less than 1 day" : `${r.days_in_office} days`} in this office</span>}
              {!r.received_at && <span className="days">Waiting to be received</span>}
            </li>
          ))}
        </ol>
      )}
    </Modal>
  );
}

function Documents({ user, notify }) {
  const isRO = user.role === "records_officer";
  const [docs, setDocs] = useState([]);
  const [offices, setOffices] = useState([]);
  const [q, setQ] = useState("");
  const [status, setStatus] = useState("all");
  const [page, setPage] = useState(1);
  const [history, setHistory] = useState(null);
  const [forward, setForward] = useState(null);
  const [form, setForm] = useState(null);
  const [toOffice, setToOffice] = useState("");

  async function load() {
    try {
      const [d, o] = await Promise.all([api("documents.php"), api("offices.php")]);
      setDocs(d.documents);
      setOffices(o.offices);
    } catch (e) {
      notify(e.message, "error");
    }
  }
  useEffect(() => { load(); }, []);

  const filtered = useMemo(() => {
    const t = q.trim().toLowerCase();
    return docs.filter(
      (d) =>
        (status === "all" || d.status === status) &&
        (!t || [d.tracking_number, d.title, d.sender, d.office_name].some((v) => v.toLowerCase().includes(t)))
    );
  }, [docs, q, status]);
  const pages = Math.max(1, Math.ceil(filtered.length / PAGE_SIZE));
  const shown = filtered.slice((page - 1) * PAGE_SIZE, page * PAGE_SIZE);
  useEffect(() => { setPage(1); }, [q, status]);
  useEffect(() => { setPage((current) => Math.min(current, pages)); }, [pages]);

  const count = (s) => docs.filter((d) => d.status === s).length;

  async function run(fn, okText) {
    try {
      await fn();
      notify(okText);
      await load();
    } catch (e) {
      notify(e.message, "error");
    }
  }

  const receive = (d) =>
    run(() => api("routing.php", "POST", { action: "receive", document_id: d.id }), `${d.tracking_number} received.`);

  const doForward = (e) => {
    e.preventDefault();
    const d = forward;
    run(() => api("routing.php", "POST", { action: "forward", document_id: d.id, to_office_id: Number(toOffice) }), `${d.tracking_number} forwarded.`).then(() => setForward(null));
  };

  const remove = (d) => {
    if (!window.confirm(`Delete ${d.tracking_number}?`)) return;
    run(() => api("documents.php", "DELETE", { id: d.id }), "Document deleted.");
  };

  const save = async (e) => {
    e.preventDefault();
    try {
      const f = form;
      const d = await api("documents.php", f.id ? "PUT" : "POST", f);
      notify(f.id ? "Document updated." : `Document registered. Tracking number: ${d.tracking_number}`);
      setForm(null);
      load();
    } catch (err) {
      notify(err.message, "error");
    }
  };

  return (
    <>
      <div className="cards">
        <div className="card"><span>{isRO ? "All documents" : "Documents at your office"}</span><strong>{docs.length}</strong></div>
        <div className="card"><span>In transit</span><strong>{count("in_transit")}</strong></div>
        <div className="card"><span>Received</span><strong>{count("received")}</strong></div>
      </div>

      <div className="toolbar">
        <input type="search" placeholder="Search documents or offices" value={q} onChange={(e) => setQ(e.target.value)} aria-label="Search by tracking number, title, sender or office" />
        <select value={status} onChange={(e) => setStatus(e.target.value)} aria-label="Filter by status">
          <option value="all">All statuses</option>
          <option value="in_transit">In transit</option>
          <option value="received">Received</option>
        </select>
        {isRO && <button className="btn primary" onClick={() => setForm({ title: "", sender: "", received_date: new Date().toISOString().slice(0, 10) })}>Register document</button>}
      </div>

      <table className="table">
        <thead><tr><th>Tracking no.</th><th>Title</th><th>Sender</th><th>Received</th><th>Current office</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody>
          {shown.map((d) => (
            <tr key={d.id}>
              <td data-label="Tracking no."><strong>{d.tracking_number}</strong></td>
              <td data-label="Title">{d.title}</td>
              <td data-label="Sender">{d.sender}</td>
              <td data-label="Received">{d.received_date}</td>
              <td data-label="Current office">{d.office_name}</td>
              <td data-label="Status"><span className={`badge ${d.status}`}>{STATUS[d.status]}</span></td>
              <td data-label="Actions" className="actions">
                <button className="btn small" onClick={() => setHistory(d)}>History</button>
                {d.status === "in_transit" && Number(d.current_office_id) === Number(user.office_id) && (
                  <button className="btn small gold" onClick={() => receive(d)}>Receive</button>
                )}
                {d.status === "received" && Number(d.current_office_id) === Number(user.office_id) && (
                  <button className="btn small gold" onClick={() => { setForward(d); setToOffice(""); }}>Forward</button>
                )}
                {isRO && <button className="btn small" onClick={() => setForm({ id: d.id, title: d.title, sender: d.sender, received_date: d.received_date })}>Edit</button>}
                {isRO && <button className="btn small danger" onClick={() => remove(d)}>Delete</button>}
              </td>
            </tr>
          ))}
          {!shown.length && <tr><td colSpan="7" className="empty">No documents match.</td></tr>}
        </tbody>
      </table>

      {pages > 1 && (
        <div className="pager">
          <button className="btn small" disabled={page === 1} onClick={() => setPage(page - 1)}>Previous</button>
          <span>Page {page} of {pages}</span>
          <button className="btn small" disabled={page === pages} onClick={() => setPage(page + 1)}>Next</button>
        </div>
      )}

      {history && <History doc={history} onClose={() => setHistory(null)} />}

      {forward && (
        <Modal title={`Forward ${forward.tracking_number}`} onClose={() => setForward(null)}>
          <form onSubmit={doForward}>
            <label>Send to office
              <select value={toOffice} onChange={(e) => setToOffice(e.target.value)} required>
                <option value="">Choose an office</option>
                {offices.filter((o) => Number(o.id) !== Number(user.office_id)).map((o) => <option key={o.id} value={o.id}>{o.office_name}</option>)}
              </select>
            </label>
            <button className="btn primary">Forward document</button>
          </form>
        </Modal>
      )}

      {form && (
        <Modal title={form.id ? "Edit document" : "Register document"} onClose={() => setForm(null)}>
          <form onSubmit={save}>
            <label>Title<input value={form.title} onChange={(e) => setForm({ ...form, title: e.target.value })} required /></label>
            <label>Sender<input value={form.sender} onChange={(e) => setForm({ ...form, sender: e.target.value })} required /></label>
            <label>Date received<input type="date" value={form.received_date} onChange={(e) => setForm({ ...form, received_date: e.target.value })} required /></label>
            <button className="btn primary">{form.id ? "Save changes" : "Register document"}</button>
          </form>
        </Modal>
      )}
    </>
  );
}

function Offices({ notify }) {
  const [rows, setRows] = useState([]);
  const [form, setForm] = useState(null);

  const load = () => api("offices.php").then((d) => setRows(d.offices)).catch((e) => notify(e.message, "error"));
  useEffect(() => { load(); }, []);

  const save = async (e) => {
    e.preventDefault();
    try {
      await api("offices.php", form.id ? "PUT" : "POST", form);
      notify(form.id ? "Office updated." : "Office added.");
      setForm(null);
      load();
    } catch (err) {
      notify(err.message, "error");
    }
  };
  const remove = async (o) => {
    if (!window.confirm(`Delete ${o.office_name}?`)) return;
    try {
      await api("offices.php", "DELETE", { id: o.id });
      notify("Office deleted.");
      load();
    } catch (err) {
      notify(err.message, "error");
    }
  };

  return (
    <>
      <div className="toolbar"><button className="btn primary" onClick={() => setForm({ office_name: "", location: "", contact_number: "" })}>Add office</button></div>
      <table className="table">
        <thead><tr><th>Office</th><th>Location</th><th>Contact</th><th>Actions</th></tr></thead>
        <tbody>
          {rows.map((o) => (
            <tr key={o.id}>
              <td data-label="Office"><strong>{o.office_name}</strong></td>
              <td data-label="Location">{o.location}</td>
              <td data-label="Contact">{o.contact_number}</td>
              <td data-label="Actions" className="actions">
                <button className="btn small" onClick={() => setForm(o)}>Edit</button>
                <button className="btn small danger" onClick={() => remove(o)}>Delete</button>
              </td>
            </tr>
          ))}
        </tbody>
      </table>
      {form && (
        <Modal title={form.id ? "Edit office" : "Add office"} onClose={() => setForm(null)}>
          <form onSubmit={save}>
            <label>Office name<input value={form.office_name} onChange={(e) => setForm({ ...form, office_name: e.target.value })} required /></label>
            <label>Location<input value={form.location} onChange={(e) => setForm({ ...form, location: e.target.value })} required /></label>
            <label>Contact number<input value={form.contact_number} onChange={(e) => setForm({ ...form, contact_number: e.target.value })} required /></label>
            <button className="btn primary">{form.id ? "Save changes" : "Add office"}</button>
          </form>
        </Modal>
      )}
    </>
  );
}

function Logs({ notify }) {
  const [logs, setLogs] = useState([]);
  const [docs, setDocs] = useState([]);
  const [offices, setOffices] = useState([]);
  const [form, setForm] = useState(null);

  async function load() {
    try {
      const [l, d, o] = await Promise.all([api("routing.php"), api("documents.php"), api("offices.php")]);
      setLogs(l.logs);
      setDocs(d.documents);
      setOffices(o.offices);
    } catch (e) {
      notify(e.message, "error");
    }
  }
  useEffect(() => { load(); }, []);

  const edit = (l) => setForm({ id: l.id, document_id: l.document_id, from_office_id: l.from_office_id ?? "", to_office_id: l.to_office_id, forwarded_at: toInput(l.forwarded_at), received_at: toInput(l.received_at) });

  const save = async (e) => {
    e.preventDefault();
    try {
      await api("routing.php", form.id ? "PUT" : "POST", { ...form, action: "create" });
      notify(form.id ? "Routing log updated." : "Routing log added.");
      setForm(null);
      load();
    } catch (err) {
      notify(err.message, "error");
    }
  };
  const remove = async (l) => {
    if (!window.confirm("Delete this routing log?")) return;
    try {
      await api("routing.php", "DELETE", { id: l.id });
      notify("Routing log deleted.");
      load();
    } catch (err) {
      notify(err.message, "error");
    }
  };

  const officeSelect = (key, optional) => (
    <select value={form[key]} onChange={(e) => setForm({ ...form, [key]: e.target.value })} required={!optional}>
      <option value="">{optional ? "None (registration)" : "Choose an office"}</option>
      {offices.map((o) => <option key={o.id} value={o.id}>{o.office_name}</option>)}
    </select>
  );

  return (
    <>
      <div className="toolbar"><button className="btn primary" onClick={() => setForm({ document_id: "", from_office_id: "", to_office_id: "", forwarded_at: "", received_at: "" })}>Add routing log</button></div>
      <table className="table">
        <thead><tr><th>Document</th><th>From</th><th>To</th><th>Forwarded</th><th>Received</th><th>Actions</th></tr></thead>
        <tbody>
          {logs.map((l) => (
            <tr key={l.id}>
              <td data-label="Document"><strong>{l.tracking_number}</strong></td>
              <td data-label="From">{l.from_office || "—"}</td>
              <td data-label="To">{l.to_office}</td>
              <td data-label="Forwarded">{fmt(l.forwarded_at)}</td>
              <td data-label="Received">{fmt(l.received_at)}</td>
              <td data-label="Actions" className="actions">
                <button className="btn small" onClick={() => edit(l)}>Edit</button>
                <button className="btn small danger" onClick={() => remove(l)}>Delete</button>
              </td>
            </tr>
          ))}
          {!logs.length && <tr><td colSpan="6" className="empty">No routing logs yet.</td></tr>}
        </tbody>
      </table>
      {form && (
        <Modal title={form.id ? "Edit routing log" : "Add routing log"} onClose={() => setForm(null)}>
          <form onSubmit={save}>
            <label>Document
              <select disabled={!!form.id} value={form.document_id} onChange={(e) => setForm({ ...form, document_id: e.target.value })} required>
                <option value="">Choose a document</option>
                {docs.map((d) => <option key={d.id} value={d.id}>{d.tracking_number}: {d.title}</option>)}
              </select>
            </label>
            <label>From office{officeSelect("from_office_id", true)}</label>
            <label>To office{officeSelect("to_office_id", false)}</label>
            <label>Forwarded at<input type="datetime-local" step="1" value={form.forwarded_at} onChange={(e) => setForm({ ...form, forwarded_at: e.target.value })} /></label>
            <label>Received at<input type="datetime-local" step="1" value={form.received_at} onChange={(e) => setForm({ ...form, received_at: e.target.value })} /></label>
            <button className="btn primary">{form.id ? "Save changes" : "Add routing log"}</button>
          </form>
        </Modal>
      )}
    </>
  );
}

export default function App() {
  const [user, setUser] = useState(undefined);
  const [tab, setTab] = useState("documents");
  const [toast, setToast] = useState(null);

  const notify = (text, type = "ok") => {
    setToast({ text, type });
    setTimeout(() => setToast(null), 4000);
  };

  useEffect(() => {
    api("me.php").then((d) => setUser(d.user)).catch(() => setUser(null));
  }, []);

  if (user === undefined) return <div className="center muted">Loading…</div>;
  if (!user) return <Login onLogin={(u) => { setUser(u); setTab("documents"); }} />;

  const isRO = user.role === "records_officer";
  const tabs = isRO
    ? [["documents", "Documents"], ["offices", "Offices"], ["logs", "Routing logs"]]
    : [["documents", "Documents"]];

  const logout = async () => {
    try { await api("logout.php", "POST"); } catch (err) { notify(err.message, "error"); return; }
    setUser(null);
  };

  return (
    <div className="rd-app">
      <header className="rd-topbar">
        <div className="rd-brand">RutaDocs</div>
        <nav className="rd-tabs">
          {tabs.map(([k, label]) => (
            <button key={k} className={tab === k ? "active" : ""} aria-current={tab === k ? "page" : undefined} onClick={() => setTab(k)}>{label}</button>
          ))}
        </nav>
        <div className="rd-who">
          <span>{user.full_name}<small>{isRO ? "Records Officer" : "Office Staff"}</small></span>
          <button className="btn ghost light" onClick={logout}>Log out</button>
        </div>
      </header>
      <main className="rd-content">
        {toast && <div className={`alert ${toast.type}`} role="status">{toast.text}</div>}
        {tab === "documents" && <Documents user={user} notify={notify} />}
        {tab === "offices" && isRO && <Offices notify={notify} />}
        {tab === "logs" && isRO && <Logs notify={notify} />}
      </main>
    </div>
  );
}
