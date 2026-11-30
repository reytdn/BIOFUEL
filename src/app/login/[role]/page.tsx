import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { LoginView } from "@/components/auth/LoginView";
import { ROLES, ROLE_KEYS, type RoleKey } from "@/lib/loginRoles";

export function generateStaticParams() {
  return ROLE_KEYS.map((role) => ({ role }));
}

export function generateMetadata({
  params,
}: {
  params: { role: string };
}): Metadata {
  const role = ROLES[params.role as RoleKey];
  return { title: role ? `${role.heading} | BioLoop` : "Login | BioLoop" };
}

export default function RoleLoginPage({ params }: { params: { role: string } }) {
  if (!ROLE_KEYS.includes(params.role as RoleKey)) notFound();
  return <LoginView role={ROLES[params.role as RoleKey]} />;
}
