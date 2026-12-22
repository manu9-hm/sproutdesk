'use client';

import Link from 'next/link';
import { usePathname, useRouter } from 'next/navigation';
import { send } from '@/lib/client';

const LINKS = {
  admin: [['/dashboard', 'Today'], ['/admissions', 'Admissions'], ['/register', 'Register'], ['/children', 'Children'], ['/billing', 'Billing']],
  teacher: [['/register', 'Register'], ['/children', 'Children']],
  parent: [['/children', 'My children'], ['/billing', 'Fees']],
};

export default function Nav({ user }) {
  const pathname = usePathname();
  const router = useRouter();

  async function signOut() {
    await send('DELETE', '/session');
    router.push('/login');
    router.refresh();
  }

  return (
    <header className="spine">
      <p className="brand">SproutDesk</p>
      <nav aria-label="Main">
        <ul>
          {LINKS[user.role].map(([href, label]) => (
            <li key={href}>
              <Link href={href} aria-current={pathname.startsWith(href) ? 'page' : undefined}>{label}</Link>
            </li>
          ))}
        </ul>
      </nav>
      <div className="spine-foot">
        <Link href="/account">{user.name}</Link>
        <button type="button" onClick={signOut}>Sign out</button>
      </div>
    </header>
  );
}
