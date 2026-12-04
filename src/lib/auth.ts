import type { RoleKey } from "@/lib/loginRoles";

export interface SessionUser {
  email: string;
  fullName: string;
  role: RoleKey;
}

/** Asks the server who is signed in (session cookie is httpOnly, so JS can't read it). */
export async function getSessionUser(): Promise<SessionUser | null> {
  try {
    const res = await fetch("/api/auth/me", { cache: "no-store" });
    if (!res.ok) return null;
    const data = await res.json();
    return data.user ?? null;
  } catch {
    return null;
  }
}

export async function hasSession(): Promise<boolean> {
  return (await getSessionUser()) !== null;
}

export async function signOut() {
  try {
    await fetch("/api/auth/logout", { method: "POST" });
  } catch {}
}
