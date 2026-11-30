export type RoleKey = "donor" | "admin" | "operator" | "adviser";

export interface LoginRole {
  key: RoleKey;
  /** Small label above the form, e.g. "DONOR LOGIN" */
  eyebrow: string;
  /** Role name shown on the description panel */
  roleName: string;
  heading: string;
  subtitle: string;
  emailPlaceholder: string;
  tagline: string;
  who: string;
  /** "What you can do" items (from Table 1: System Users in the proposal) */
  can: string[];
  cannot?: string;
  /** Optional notice shown above the Log In button */
  note?: string;
  allowRequestAccess: boolean;
}

export const ROLE_KEYS: RoleKey[] = ["donor", "admin", "operator", "adviser"];

export const ROLES: Record<RoleKey, LoginRole> = {
  donor: {
    key: "donor",
    eyebrow: "DONOR LOGIN",
    roleName: "Donor",
    heading: "Welcome back",
    subtitle: "Track your donations and BioPoints.",
    emailPlaceholder: "name@email.com",
    tagline: "Turn used cooking oil into rewards.",
    who: "UCO contributor: household, restaurant, school canteen or institution.",
    can: [
      "View your own donation history and total volume",
      "Check your BioPoints and redemption history",
      "Get SMS or in-app updates when your points change",
    ],
    cannot: "Operational and batch data",
    allowRequestAccess: true,
  },
  admin: {
    key: "admin",
    eyebrow: "ADMIN LOGIN",
    roleName: "Admin",
    heading: "Admin login",
    subtitle: "Restricted to authorized administrators.",
    emailPlaceholder: "admin@organization.com",
    tagline: "Run the whole BioLoop platform.",
    who: "Team lead and system owner.",
    can: [
      "Full access to all modules",
      "Manage user accounts and roles",
      "Configure bins, reward rates and system settings",
      "Generate and export all reports",
      "Final authority on batch release",
    ],
    note: "A verification code is required after your password.",
    allowRequestAccess: false,
  },
  operator: {
    key: "operator",
    eyebrow: "OPERATOR LOGIN",
    roleName: "Operator",
    heading: "Operator login",
    subtitle: "Log pickups, batches, tests and deliveries.",
    emailPlaceholder: "operator@organization.com",
    tagline: "From pickup to delivery, on record.",
    who: "Team member handling collections, processing and deliveries.",
    can: [
      "Log bin pickups and update bin status",
      "Create and manage batch records",
      "Enter test results and link them to batches",
      "Create and update delivery orders",
    ],
    cannot: "System settings and reward configuration",
    allowRequestAccess: true,
  },
  adviser: {
    key: "adviser",
    eyebrow: "ADVISER LOGIN",
    roleName: "Adviser / Supervisor",
    heading: "Adviser login",
    subtitle: "Review testing records and batch history.",
    emailPlaceholder: "adviser@school.edu",
    tagline: "Review and sign off with confidence.",
    who: "Faculty adviser or designated lab supervisor.",
    can: [
      "Read-only access to testing records and batch history",
      "Add remarks or sign-off notes to test entries",
      "View reports (exports need Admin approval)",
    ],
    cannot: "Donor and reward data",
    note: "Read-only access. Remarks are recorded under your name.",
    allowRequestAccess: true,
  },
};

/**
 * Where each role lands after a successful login.
 * Only the monitoring dashboard exists today, so every role goes to "/".
 * Point these at role-specific pages (e.g. "/donor") once they are built.
 */
export const ROLE_HOME: Record<RoleKey, string> = {
  donor: "/",
  admin: "/",
  operator: "/",
  adviser: "/",
};
