// Usage: npm run user:totp -- <admin-email>   (2-step login is for admins only)
// Creates a secret, saves it for that account and prints the key to add to an authenticator app.
import { randomBytes } from "node:crypto";
import mysql from "mysql2/promise";
import { loadEnv } from "./_env.mjs";

loadEnv();
const email = (process.argv[2] || "").trim().toLowerCase();
if (!email) {
  console.error("Usage: npm run user:totp -- <email>");
  process.exit(1);
}
const B32 = "ABCDEFGHIJKLMNOPQRSTUVWXYZ234567";
let bits = "";
for (const b of randomBytes(20)) bits += b.toString(2).padStart(8, "0");
let secret = "";
for (let i = 0; i + 5 <= bits.length; i += 5) secret += B32[parseInt(bits.slice(i, i + 5), 2)];

const db = await mysql.createConnection({
  host: process.env.DB_HOST || "127.0.0.1",
  port: Number(process.env.DB_PORT || 3306),
  user: process.env.DB_USER || "root",
  password: process.env.DB_PASSWORD || "",
  database: process.env.DB_NAME || "bioloop",
});
try {
  const [res] = await db.query(
    "UPDATE admins SET totp_secret = ?, totp_enabled = 1 WHERE email = ?",
    [secret, email]
  );
  if (!res.affectedRows) throw new Error("No admin with that email.");
  console.log("2-step login is ON for", email);
  console.log("Add this key in Google Authenticator / Authy (time-based):", secret);
  console.log(`otpauth://totp/BioLoop:${encodeURIComponent(email)}?secret=${secret}&issuer=BioLoop`);
} catch (e) {
  console.error(e.message);
  process.exitCode = 1;
} finally {
  await db.end();
}
