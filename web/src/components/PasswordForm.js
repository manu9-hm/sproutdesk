'use client';

import { useRef, useState } from 'react';
import { useAction } from '@/lib/client';
import Field from './Field';
import Problem from './Problem';

export default function PasswordForm() {
  const { run, pending, error, fields } = useAction();
  const [saved, setSaved] = useState(false);
  const form = useRef(null);

  function submit(event) {
    event.preventDefault();
    setSaved(false);
    run('POST', '/me/password', Object.fromEntries(new FormData(event.currentTarget)), () => {
      form.current?.reset();
      setSaved(true);
    });
  }

  return (
    <form ref={form} onSubmit={submit} className="narrow" noValidate>
      <h2>Change password</h2>
      <Problem>{error}</Problem>
      {saved && <p role="status">Password changed. Other devices have been signed out.</p>}
      <Field label="Current password" name="current_password" type="password" autoComplete="current-password" error={fields.current_password} />
      <Field label="New password" name="new_password" type="password" autoComplete="new-password" hint="At least 10 characters." error={fields.new_password} />
      <button className="primary" disabled={pending}>Change password</button>
    </form>
  );
}
