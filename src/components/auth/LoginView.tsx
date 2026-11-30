"use client";

import React, { useState } from "react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { Check, ChevronDown, Droplet, Eye, Lock, ShieldCheck, Wrench } from "lucide-react";
import { isSupabaseConfigured, supabase } from "@/lib/supabase";
import { markDemoLoggedIn } from "@/lib/auth";
import { ROLES, ROLE_HOME, ROLE_KEYS, type LoginRole, type RoleKey } from "@/lib/loginRoles";

const ROLE_ICONS: Record<RoleKey, React.ComponentType<{ className?: string }>> = {
  donor: Droplet,
  admin: ShieldCheck,
  operator: Wrench,
  adviser: Eye,
};

// Optional: set NEXT_PUBLIC_SUPPORT_EMAIL in .env.local to enable the
// "Request access" and "Need help?" links.
const supportEmail = process.env.NEXT_PUBLIC_SUPPORT_EMAIL;
const supportHref = (subject: string) =>
  supportEmail ? `mailto:${supportEmail}?subject=${encodeURIComponent(subject)}` : "#";

function BioLoopMark({ className }: { className?: string }) {
  return (
    <svg
      viewBox="0 0 24 24"
      fill="none"
      stroke="currentColor"
      strokeWidth="2"
      strokeLinecap="round"
      strokeLinejoin="round"
      className={className}
      aria-hidden="true"
    >
      <path d="M20 12a8 8 0 1 1-4-6.9" />
      <path d="M12 8c2 1 3 3 2 5s-3 2-4 1" />
    </svg>
  );
}

interface MfaState {
  factorId: string;
  challengeId: string;
}

export function LoginView({ role }: { role: LoginRole }) {
  const router = useRouter();
  const RoleIcon = ROLE_ICONS[role.key];

  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [remember, setRemember] = useState(false);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState("");
  const [info, setInfo] = useState("");
  const [mfa, setMfa] = useState<MfaState | null>(null);
  const [code, setCode] = useState("");
  const [roleMenuOpen, setRoleMenuOpen] = useState(false);

  const goHome = () => {
    router.push(ROLE_HOME[role.key]);
    router.refresh();
  };

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault();
    setError("");
    setInfo("");

    if (!email.trim() || !password) {
      setError("Enter your email and password.");
      return;
    }

    // Same convention as the rest of the app: works out of the box without
    // Supabase. In this demo mode the credentials are NOT checked.
    const client = supabase;
    if (!isSupabaseConfigured || !client) {
      markDemoLoggedIn(remember);
      goHome();
      return;
    }

    setLoading(true);
    const { data, error: signInError } = await client.auth.signInWithPassword({
      email: email.trim(),
      password,
    });
    if (signInError || !data.user) {
      setLoading(false);
      setError(signInError?.message ?? "Could not sign in. Check your details and try again.");
      return;
    }

    // The account must belong to the role of this login screen.
    const { data: profile } = await client
      .from("profiles")
      .select("role")
      .eq("id", data.user.id)
      .maybeSingle();
    if (!profile || profile.role !== role.key) {
      await client.auth.signOut();
      setLoading(false);
      setError(`This account is not ${role.roleName === "Admin" ? "an" : "a"} ${role.roleName} account. Use the login for your role.`);
      return;
    }

    // Two-factor: if the account has an authenticator app enrolled, ask for the code.
    const { data: aal } = await client.auth.mfa.getAuthenticatorAssuranceLevel();
    if (aal && aal.nextLevel === "aal2" && aal.currentLevel !== "aal2") {
      const { data: factors } = await client.auth.mfa.listFactors();
      const totp = factors?.totp?.[0];
      if (totp) {
        const { data: challenge, error: challengeError } = await client.auth.mfa.challenge({
          factorId: totp.id,
        });
        if (challengeError || !challenge) {
          await client.auth.signOut();
          setLoading(false);
          setError(challengeError?.message ?? "Could not start verification.");
          return;
        }
        setMfa({ factorId: totp.id, challengeId: challenge.id });
        setLoading(false);
        return;
      }
    }

    setLoading(false);
    goHome();
  }

  async function handleVerify(e: React.FormEvent) {
    e.preventDefault();
    setError("");
    const client = supabase;
    if (!mfa || !client) return;
    if (!/^\d{6}$/.test(code)) {
      setError("Enter the 6-digit code from your authenticator app.");
      return;
    }
    setLoading(true);
    const { error: verifyError } = await client.auth.mfa.verify({
      factorId: mfa.factorId,
      challengeId: mfa.challengeId,
      code,
    });
    setLoading(false);
    if (verifyError) {
      setError(verifyError.message);
      return;
    }
    goHome();
  }

  async function handleForgotPassword() {
    setError("");
    setInfo("");
    if (!email.trim()) {
      setError("Enter your email first, then tap Forgot password.");
      return;
    }
    const client = supabase;
    if (!isSupabaseConfigured || !client) {
      setInfo("Password reset needs Supabase. Connect it in .env.local first.");
      return;
    }
    const { error: resetError } = await client.auth.resetPasswordForEmail(email.trim(), {
      redirectTo: `${window.location.origin}/login/${role.key}`,
    });
    if (resetError) setError(resetError.message);
    else setInfo("If that email has an account, a reset link is on its way.");
  }

  const inputClass =
    "h-12 w-full rounded-[14px] border border-[#dbe3de] bg-white px-4 text-sm text-[#0f1f17] placeholder:text-[#6b7a72] outline-none transition focus:border-[#14452f] focus:ring-2 focus:ring-[#14452f]/10";
  const labelClass = "text-[11px] font-bold tracking-[0.08em] text-[#5c6b63]";

  return (
    <main className="flex min-h-screen text-[#0f1f17]">
      {/* Left: role description */}
      <aside className="hidden flex-col bg-[#1c4a33] px-14 py-10 text-white lg:flex lg:w-[45%] xl:w-[640px] xl:flex-none">
        <div className="flex items-center gap-3">
          <div className="flex h-[42px] w-[42px] items-center justify-center rounded-full border border-[#2c6044] bg-[#14452f]">
            <BioLoopMark className="h-6 w-6" />
          </div>
          <span className="text-xl font-extrabold">BioLoop</span>
        </div>

        <div className="mt-[clamp(48px,14vh,130px)] mb-auto">
          <p className="text-xs font-bold uppercase tracking-[0.1em] text-[#8fd4a8]">
            {role.roleName}
          </p>
          <h2 className="mt-3 text-[clamp(32px,3.2vw,46px)] font-extrabold leading-[1.1] tracking-tight">
            {role.tagline}
          </h2>
          <p className="mt-3 max-w-[480px] text-[17px] leading-[1.5] text-[#cfe6d8]">{role.who}</p>

          <p className="mb-2 mt-9 text-xs font-bold tracking-[0.1em] text-[#8fd4a8]">WHAT YOU CAN DO</p>
          <ul className="max-w-[500px]">
            {role.can.map((item) => (
              <li key={item} className="flex items-start gap-3.5 py-[9px] text-base leading-[1.45] text-[#e6f1ea]">
                <span className="mt-px flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-[#2c6044]">
                  <Check className="h-3.5 w-3.5 text-[#8fd4a8]" strokeWidth={3} />
                </span>
                <span>{item}</span>
              </li>
            ))}
          </ul>

          {role.cannot && (
            <div className="mt-[18px] flex max-w-[500px] items-start gap-3.5 border-t border-[#2c6044] pt-[18px] text-sm leading-[1.45] text-[#a9cdb8]">
              <span className="flex h-6 w-6 shrink-0 items-center justify-center">
                <Lock className="h-4 w-4" />
              </span>
              <span>
                <b className="text-[#cfe6d8]">Not available:</b> {role.cannot}
              </span>
            </div>
          )}
        </div>

        <p className="text-xs leading-normal text-[#a9cdb8]">
          NU Bacolod Incorporated and University of Negros Occidental – Recoletos
        </p>
      </aside>

      {/* Right: form */}
      <section className="flex flex-1 flex-col bg-[#f4f6f4]">
        <div className="flex h-[72px] shrink-0 items-center justify-between px-6 sm:px-12">
          <div className="flex items-center gap-2.5 lg:invisible">
            <div className="flex h-9 w-9 items-center justify-center rounded-full bg-[#14452f] text-white">
              <BioLoopMark className="h-5 w-5" />
            </div>
            <span className="text-lg font-extrabold">BioLoop</span>
          </div>
          <a
            href={supportHref("BioLoop login help")}
            className="text-sm font-bold text-[#14452f] hover:underline"
          >
            Need help?
          </a>
        </div>

        <div className="flex flex-1 items-start justify-center px-6 pb-12 pt-4 lg:pt-12">
          <div className="w-full max-w-[400px]">
            <div className="flex items-center gap-3">
              <div className="flex h-11 w-11 items-center justify-center rounded-[14px] bg-[#e3efe7]">
                <RoleIcon className="h-[22px] w-[22px] text-[#14452f]" />
              </div>
              <span className="text-xs font-bold tracking-[0.08em] text-[#5c6b63]">{role.eyebrow}</span>
            </div>
            <h1 className="mb-1 mt-4 text-[32px] font-extrabold tracking-tight">{role.heading}</h1>
            <p className="text-[15px] text-[#5c6b63]">{role.subtitle}</p>

            {!mfa ? (
              <form onSubmit={handleSubmit} className="mt-6" noValidate>
                <div className="flex flex-col gap-4">
                  <div>
                    <label htmlFor="email" className={`mb-1.5 block ${labelClass}`}>EMAIL</label>
                    <input
                      id="email"
                      type="email"
                      autoComplete="email"
                      value={email}
                      onChange={(e) => setEmail(e.target.value)}
                      placeholder={role.emailPlaceholder}
                      className={inputClass}
                    />
                  </div>
                  <div>
                    <div className="mb-1.5 flex items-center justify-between">
                      <label htmlFor="password" className={labelClass}>PASSWORD</label>
                      <button
                        type="button"
                        onClick={handleForgotPassword}
                        className="text-xs font-bold text-[#14452f] hover:underline"
                      >
                        Forgot password?
                      </button>
                    </div>
                    <input
                      id="password"
                      type="password"
                      autoComplete="current-password"
                      value={password}
                      onChange={(e) => setPassword(e.target.value)}
                      placeholder="Enter your password"
                      className={inputClass}
                    />
                  </div>
                </div>

                <label className="mt-4 flex cursor-pointer items-center gap-2 text-[13px] text-[#3d4c44]">
                  <input
                    type="checkbox"
                    checked={remember}
                    onChange={(e) => setRemember(e.target.checked)}
                    className="h-4 w-4 rounded-[5px] border-[#9fb0a6] accent-[#14452f]"
                  />
                  Keep me signed in
                </label>

                {role.note && (
                  <div className="mt-4 flex items-center gap-2.5 rounded-xl bg-[#e9f2ec] px-3.5 py-2.5 text-[13px] leading-[1.4] text-[#14452f]">
                    <ShieldCheck className="h-[18px] w-[18px] shrink-0" />
                    <span>{role.note}</span>
                  </div>
                )}

                {error && (
                  <p role="alert" className="mt-4 text-sm font-medium text-[#b3261e]">{error}</p>
                )}
                {info && <p role="status" className="mt-4 text-sm font-medium text-[#14452f]">{info}</p>}
                {!isSupabaseConfigured && (
                  <p className="mt-4 rounded-xl bg-[#fbefc7] px-3.5 py-2.5 text-xs leading-[1.4] text-[#7a5a00]">
                    Demo mode: Supabase is not connected, so your details are not checked.
                  </p>
                )}

                <button
                  type="submit"
                  disabled={loading}
                  className="mt-5 h-[50px] w-full rounded-full bg-[#14452f] text-[15px] font-bold text-white transition hover:bg-[#0f3624] disabled:opacity-60"
                >
                  {loading ? "Logging in…" : "Log In"}
                </button>
              </form>
            ) : (
              <form onSubmit={handleVerify} className="mt-6" noValidate>
                <label htmlFor="code" className={`mb-1.5 block ${labelClass}`}>VERIFICATION CODE</label>
                <input
                  id="code"
                  inputMode="numeric"
                  autoComplete="one-time-code"
                  maxLength={6}
                  value={code}
                  onChange={(e) => setCode(e.target.value.replace(/\D/g, ""))}
                  placeholder="6-digit code"
                  className={`${inputClass} tracking-[0.4em]`}
                />
                <p className="mt-2 text-[13px] text-[#5c6b63]">Open your authenticator app and enter the code.</p>
                {error && <p role="alert" className="mt-4 text-sm font-medium text-[#b3261e]">{error}</p>}
                <button
                  type="submit"
                  disabled={loading}
                  className="mt-5 h-[50px] w-full rounded-full bg-[#14452f] text-[15px] font-bold text-white transition hover:bg-[#0f3624] disabled:opacity-60"
                >
                  {loading ? "Verifying…" : "Verify"}
                </button>
                <button
                  type="button"
                  onClick={async () => {
                    await supabase?.auth.signOut();
                    setMfa(null);
                    setCode("");
                    setError("");
                  }}
                  className="mt-3 w-full text-center text-sm font-semibold text-[#5c6b63] hover:underline"
                >
                  Cancel
                </button>
              </form>
            )}

            <div className="relative mt-5 flex items-center justify-between border-t border-[#e3e9e5] pt-4 text-[13px]">
              {role.allowRequestAccess ? (
                <a
                  href={supportHref(`BioLoop access request (${role.roleName})`)}
                  className="font-bold text-[#14452f] hover:underline"
                >
                  Request access
                </a>
              ) : (
                <a
                  href={supportHref("BioLoop admin account")}
                  className="text-[#5c6b63] hover:underline"
                >
                  Contact the system owner
                </a>
              )}

              <div>
                <button
                  type="button"
                  onClick={() => setRoleMenuOpen((v) => !v)}
                  aria-expanded={roleMenuOpen}
                  className="inline-flex items-center gap-1 font-semibold text-[#5c6b63] hover:text-[#14452f]"
                >
                  Switch role
                  <ChevronDown className={`h-3.5 w-3.5 transition ${roleMenuOpen ? "rotate-180" : ""}`} />
                </button>
                {roleMenuOpen && (
                  <ul className="absolute bottom-full right-0 mb-2 w-48 rounded-2xl border border-[#e6ebe7] bg-white p-1.5 shadow-lg">
                    {ROLE_KEYS.filter((k) => k !== role.key).map((k) => {
                      const Icon = ROLE_ICONS[k];
                      return (
                        <li key={k}>
                          <Link
                            href={`/login/${k}`}
                            className="flex items-center gap-2.5 rounded-xl px-3 py-2 text-sm font-semibold text-[#0f1f17] hover:bg-[#f0f3f1]"
                          >
                            <Icon className="h-4 w-4 text-[#14452f]" />
                            {ROLES[k].roleName}
                          </Link>
                        </li>
                      );
                    })}
                  </ul>
                )}
              </div>
            </div>
          </div>
        </div>
      </section>
    </main>
  );
}
