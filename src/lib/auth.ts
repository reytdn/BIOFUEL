import { isSupabaseConfigured, supabase } from "@/lib/supabase";

// Demo mode (no Supabase): a flag stands in for a real session.
const DEMO_KEY = "bioloop-demo-auth";

export function markDemoLoggedIn(remember: boolean) {
  try {
    (remember ? localStorage : sessionStorage).setItem(DEMO_KEY, "1");
  } catch {}
}

export async function hasSession(): Promise<boolean> {
  if (isSupabaseConfigured && supabase) {
    const { data } = await supabase.auth.getSession();
    return Boolean(data.session);
  }
  try {
    return Boolean(localStorage.getItem(DEMO_KEY) || sessionStorage.getItem(DEMO_KEY));
  } catch {
    return false;
  }
}

export async function signOut() {
  if (isSupabaseConfigured && supabase) await supabase.auth.signOut();
  try {
    localStorage.removeItem(DEMO_KEY);
    sessionStorage.removeItem(DEMO_KEY);
  } catch {}
}
