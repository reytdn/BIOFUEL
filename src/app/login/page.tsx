import { redirect } from "next/navigation";

// /login has no screen of its own: send people to the donor login.
// The other roles are reachable from "Switch role" on each login screen.
export default function LoginIndexPage() {
  redirect("/login/donor");
}
