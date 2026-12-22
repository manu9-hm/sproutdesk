import Nav from '@/components/Nav';
import { currentUser } from '@/lib/server';

export default async function AppLayout({ children }) {
  const user = await currentUser();
  return (
    <div className="shell">
      <Nav user={user} />
      <main>{children}</main>
    </div>
  );
}
