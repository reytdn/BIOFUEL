import { Plus_Jakarta_Sans } from "next/font/google";

const jakarta = Plus_Jakarta_Sans({
  subsets: ["latin"],
  weight: ["400", "500", "600", "700", "800"],
  fallback: ["system-ui", "-apple-system", "Segoe UI", "Arial", "sans-serif"],
});

export default function LoginLayout({
  children,
}: Readonly<{ children: React.ReactNode }>) {
  return <div className={jakarta.className}>{children}</div>;
}
