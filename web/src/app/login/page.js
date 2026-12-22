import Link from 'next/link';
import { connection } from 'next/server';
import LoginForm from '@/components/LoginForm';

export const metadata = { title: 'Sign in' };

export default async function LoginPage() {
  await connection(); // read the setting when the page is served, not when it is built
  return (
    <main className="login">
      <Link href="/" className="brand">SproutDesk</Link>
      <LoginForm showDemo={process.env.DEMO_LOGINS === 'true'} />
    </main>
  );
}
