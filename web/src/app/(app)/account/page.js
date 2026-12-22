import PasswordForm from '@/components/PasswordForm';
import { currentUser } from '@/lib/server';

export const metadata = { title: 'Account' };

export default async function AccountPage() {
  const user = await currentUser();
  return (
    <>
      <h1>{user.name}</h1>
      <p>{user.email}</p>
      <PasswordForm />
    </>
  );
}
