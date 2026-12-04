import mysql from "mysql2/promise";
import type { Pool, PoolConnection, ResultSetHeader, RowDataPacket } from "mysql2/promise";

// Reuse one pool across hot reloads in `next dev`.
const g = globalThis as unknown as { __bioloopPool?: Pool };

export function getPool(): Pool {
  if (!g.__bioloopPool) {
    const pool = mysql.createPool({
      host: process.env.DB_HOST || "127.0.0.1",
      port: Number(process.env.DB_PORT || 3306),
      user: process.env.DB_USER || "root",
      password: process.env.DB_PASSWORD || "",
      database: process.env.DB_NAME || "bioloop",
      waitForConnections: true,
      connectionLimit: 10,
      timezone: "Z", // JS <-> MySQL dates are UTC
    });
    // Every connection works in UTC so TIMESTAMP columns and NOW() agree.
    pool.on("connection", (conn: unknown) => {
      (conn as { query: (sql: string) => void }).query("SET time_zone = '+00:00'");
    });
    g.__bioloopPool = pool;
  }
  return g.__bioloopPool;
}

export async function query<T extends RowDataPacket = RowDataPacket>(
  sql: string,
  params: unknown[] = []
): Promise<T[]> {
  const [rows] = await getPool().query<T[]>(sql, params);
  return rows;
}

export async function exec(sql: string, params: unknown[] = []): Promise<ResultSetHeader> {
  const [result] = await getPool().query<ResultSetHeader>(sql, params);
  return result;
}

export async function withTransaction<T>(fn: (conn: PoolConnection) => Promise<T>): Promise<T> {
  const conn = await getPool().getConnection();
  try {
    await conn.beginTransaction();
    const out = await fn(conn);
    await conn.commit();
    return out;
  } catch (err) {
    await conn.rollback();
    throw err;
  } finally {
    conn.release();
  }
}
