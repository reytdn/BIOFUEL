"use client";

import React, { useEffect, useState } from "react";
import { CheckCircle2, ChevronRight, KeyRound, LifeBuoy, Mail, Phone, UserPlus, X } from "lucide-react";
import type { LoginRole } from "@/lib/loginRoles";

export type ModalKind = null | "help" | "forgot" | "forgot-sent" | "access" | "access-sent";

// Optional contact details for the "Need help?" window (set in .env.local).
const supportEmail = process.env.NEXT_PUBLIC_SUPPORT_EMAIL;
const supportPhone = process.env.NEXT_PUBLIC_SUPPORT_PHONE;

const primaryBtn =
  "h-10 flex-1 rounded-full bg-[#14452f] px-4 text-sm font-bold text-white transition hover:bg-[#0f3624] disabled:opacity-60";
const secondaryBtn =
  "h-10 flex-1 rounded-full border border-[#d5ded8] bg-white px-4 text-sm font-bold text-[#14452f] transition hover:bg-[#f0f3f1]";
const fieldClass =
  "h-11 w-full rounded-xl border border-[#d5ded8] bg-white px-3.5 text-sm outline-none focus:border-[#14452f] focus:ring-2 focus:ring-[#14452f]/15";
const labelClass = "mb-1.5 block text-[11px] font-bold tracking-[0.08em] text-[#5c6b63]";

function Shell({
  icon,
  title,
  onClose,
  children,
}: {
  icon: React.ReactNode;
  title: string;
  onClose: () => void;
  children: React.ReactNode;
}) {
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => e.key === "Escape" && onClose();
    window.addEventListener("keydown", onKey);
    return () => window.removeEventListener("keydown", onKey);
  }, [onClose]);

  return (
    <div
      className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
      onClick={onClose}
      role="presentation"
    >
      <div
        role="dialog"
        aria-modal="true"
        aria-label={title}
        onClick={(e) => e.stopPropagation()}
        className="relative w-full max-w-[360px] rounded-2xl bg-white p-6 shadow-2xl"
      >
        <button
          type="button"
          onClick={onClose}
          aria-label="Close"
          className="absolute right-3.5 top-3.5 rounded-full p-1 text-[#8a9890] hover:bg-[#f0f3f1]"
        >
          <X className="h-4 w-4" />
        </button>
        <div className="mb-3 flex h-10 w-10 items-center justify-center rounded-full bg-[#e3efe7] text-[#14452f]">
          {icon}
        </div>
        <h2 className="text-lg font-extrabold text-[#0f1f17]">{title}</h2>
        {children}
      </div>
    </div>
  );
}

async function postJson(url: string, body: unknown): Promise<string | null> {
  try {
    const res = await fetch(url, {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(body),
    });
    if (res.ok) return null;
    const data = await res.json().catch(() => ({}));
    return data.error ?? "Something went wrong. Try again.";
  } catch {
    return "Could not reach the server. Try again.";
  }
}

export function LoginModals({
  kind,
  setKind,
  role,
  defaultEmail,
}: {
  kind: ModalKind;
  setKind: (k: ModalKind) => void;
  role: LoginRole;
  defaultEmail: string;
}) {
  const [email, setEmail] = useState("");
  const [fullName, setFullName] = useState("");
  const [organization, setOrganization] = useState("");
  const [sentTo, setSentTo] = useState("");
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState("");
  const [tipsOpen, setTipsOpen] = useState(false);

  // Fresh state every time a window opens; reuse the email typed on the login form.
  useEffect(() => {
    setError("");
    setLoading(false);
    if (kind === "forgot" || kind === "access") setEmail(defaultEmail.trim());
    if (kind === "help") setTipsOpen(false);
  }, [kind, defaultEmail]);

  if (!kind) return null;
  const close = () => setKind(null);

  async function submitForgot(e: React.FormEvent) {
    e.preventDefault();
    if (!/^\S+@\S+\.\S+$/.test(email.trim())) return setError("Enter a valid email address.");
    setLoading(true);
    const err = await postJson("/api/auth/forgot-password", { email: email.trim(), role: role.key });
    setLoading(false);
    if (err) return setError(err);
    setSentTo(email.trim());
    setKind("forgot-sent");
  }

  async function submitAccess(e: React.FormEvent) {
    e.preventDefault();
    if (fullName.trim().length < 2) return setError("Enter your full name.");
    if (!/^\S+@\S+\.\S+$/.test(email.trim())) return setError("Enter a valid email address.");
    setLoading(true);
    const err = await postJson("/api/auth/request-access", {
      role: role.key,
      fullName: fullName.trim(),
      email: email.trim(),
      organization: organization.trim(),
    });
    setLoading(false);
    if (err) return setError(err);
    setSentTo(email.trim());
    setKind("access-sent");
  }

  if (kind === "help") {
    const row = "flex w-full items-center gap-3 rounded-xl border border-[#e3e9e5] px-3 py-2.5 text-left hover:bg-[#f7faf8]";
    const iconBox = "flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-[#e3efe7] text-[#14452f]";
    return (
      <Shell icon={<LifeBuoy className="h-5 w-5" />} title="How can we help?" onClose={close}>
        <div className="mt-4 flex flex-col gap-2">
          <button type="button" className={row} onClick={() => setTipsOpen((v) => !v)} aria-expanded={tipsOpen}>
            <span className={iconBox}><KeyRound className="h-4 w-4" /></span>
            <span className="flex-1">
              <span className="block text-sm font-bold text-[#0f1f17]">Logging in?</span>
              <span className="block text-xs text-[#5c6b63]">Password and account problems</span>
            </span>
            <ChevronRight className={`h-4 w-4 text-[#8a9890] transition ${tipsOpen ? "rotate-90" : ""}`} />
          </button>
          {tipsOpen && (
            <div className="rounded-xl bg-[#f4f6f4] p-3 text-xs leading-relaxed text-[#3d4c44]">
              <p>Use the same email you registered with, and the login for your role ({role.roleName}).</p>
              <div className="mt-2 flex flex-wrap gap-3 font-bold text-[#14452f]">
                <button type="button" className="hover:underline" onClick={() => setKind("forgot")}>
                  Reset my password
                </button>
                {role.allowRequestAccess && (
                  <button type="button" className="hover:underline" onClick={() => setKind("access")}>
                    Request access
                  </button>
                )}
              </div>
            </div>
          )}

          {supportEmail ? (
            <a href={`mailto:${supportEmail}?subject=${encodeURIComponent("BioLoop login help")}`} className={row}>
              <span className={iconBox}><Mail className="h-4 w-4" /></span>
              <span className="flex-1">
                <span className="block text-sm font-bold text-[#0f1f17]">Email support</span>
                <span className="block text-xs text-[#5c6b63]">{supportEmail}</span>
              </span>
              <ChevronRight className="h-4 w-4 text-[#8a9890]" />
            </a>
          ) : (
            <div className={`${row} cursor-not-allowed opacity-60`}>
              <span className={iconBox}><Mail className="h-4 w-4" /></span>
              <span className="flex-1">
                <span className="block text-sm font-bold text-[#0f1f17]">Email support</span>
                <span className="block text-xs text-[#5c6b63]">Not set up yet</span>
              </span>
            </div>
          )}

          {supportPhone ? (
            <a href={`tel:${supportPhone.replace(/\s+/g, "")}`} className={row}>
              <span className={iconBox}><Phone className="h-4 w-4" /></span>
              <span className="flex-1">
                <span className="block text-sm font-bold text-[#0f1f17]">Call the team</span>
                <span className="block text-xs text-[#5c6b63]">{supportPhone}</span>
              </span>
              <ChevronRight className="h-4 w-4 text-[#8a9890]" />
            </a>
          ) : (
            <div className={`${row} cursor-not-allowed opacity-60`}>
              <span className={iconBox}><Phone className="h-4 w-4" /></span>
              <span className="flex-1">
                <span className="block text-sm font-bold text-[#0f1f17]">Call the team</span>
                <span className="block text-xs text-[#5c6b63]">Not set up yet</span>
              </span>
            </div>
          )}
        </div>
        <div className="mt-4 flex">
          <button type="button" className={primaryBtn} onClick={close}>Close</button>
        </div>
      </Shell>
    );
  }

  if (kind === "forgot") {
    return (
      <Shell icon={<KeyRound className="h-5 w-5" />} title="Reset your password" onClose={close}>
        <p className="mt-1 text-sm text-[#5c6b63]">Enter your email and we will pass your request to the admin.</p>
        <form onSubmit={submitForgot} noValidate className="mt-4">
          <label htmlFor="reset-email" className={labelClass}>EMAIL</label>
          <input
            id="reset-email"
            type="email"
            autoComplete="email"
            value={email}
            onChange={(e) => setEmail(e.target.value)}
            placeholder={role.emailPlaceholder}
            className={fieldClass}
            autoFocus
          />
          {error && <p role="alert" className="mt-3 text-sm font-medium text-[#b3261e]">{error}</p>}
          <div className="mt-4 flex gap-2">
            <button type="button" className={secondaryBtn} onClick={close}>Back to login</button>
            <button type="submit" className={primaryBtn} disabled={loading}>
              {loading ? "Sending…" : "Send reset link"}
            </button>
          </div>
        </form>
      </Shell>
    );
  }

  if (kind === "forgot-sent") {
    return (
      <Shell icon={<CheckCircle2 className="h-5 w-5" />} title="Reset requested" onClose={close}>
        <p className="mt-1 text-sm text-[#5c6b63]">
          If an account exists for <b className="text-[#0f1f17]">{sentTo}</b>, the admin has been notified and will
          give you a new password.
        </p>
        <div className="mt-4 flex"><button type="button" className={primaryBtn} onClick={close}>Back to login</button></div>
      </Shell>
    );
  }

  if (kind === "access") {
    return (
      <Shell icon={<UserPlus className="h-5 w-5" />} title={`Request ${role.roleName} access`} onClose={close}>
        <p className="mt-1 text-sm text-[#5c6b63]">The admin reviews every request before creating an account.</p>
        <form onSubmit={submitAccess} noValidate className="mt-4 flex flex-col gap-3">
          <div>
            <label htmlFor="req-name" className={labelClass}>FULL NAME</label>
            <input id="req-name" value={fullName} onChange={(e) => setFullName(e.target.value)} maxLength={120} className={fieldClass} autoFocus />
          </div>
          <div>
            <label htmlFor="req-email" className={labelClass}>EMAIL</label>
            <input id="req-email" type="email" value={email} onChange={(e) => setEmail(e.target.value)} placeholder={role.emailPlaceholder} maxLength={190} className={fieldClass} />
          </div>
          <div>
            <label htmlFor="req-org" className={labelClass}>ORGANIZATION (OPTIONAL)</label>
            <input id="req-org" value={organization} onChange={(e) => setOrganization(e.target.value)} maxLength={150} className={fieldClass} />
          </div>
          {error && <p role="alert" className="text-sm font-medium text-[#b3261e]">{error}</p>}
          <div className="mt-1 flex gap-2">
            <button type="button" className={secondaryBtn} onClick={close}>Back to login</button>
            <button type="submit" className={primaryBtn} disabled={loading}>
              {loading ? "Sending…" : "Send request"}
            </button>
          </div>
        </form>
      </Shell>
    );
  }

  // access-sent
  return (
    <Shell icon={<CheckCircle2 className="h-5 w-5" />} title="Request sent" onClose={close}>
      <p className="mt-1 text-sm text-[#5c6b63]">
        The admin will review your request and contact you at <b className="text-[#0f1f17]">{sentTo}</b>.
      </p>
      <div className="mt-4 flex"><button type="button" className={primaryBtn} onClick={close}>Back to login</button></div>
    </Shell>
  );
}
