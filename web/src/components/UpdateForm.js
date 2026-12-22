'use client';

import { useRef } from 'react';
import { useAction } from '@/lib/client';
import Field from './Field';
import Problem from './Problem';

export default function UpdateForm({ childId }) {
  const { run, pending, error, fields } = useAction();
  const form = useRef(null);

  function submit(event) {
    event.preventDefault();
    run('POST', `/children/${childId}/updates`, Object.fromEntries(new FormData(event.currentTarget)), () => form.current?.reset());
  }

  return (
    <form ref={form} onSubmit={submit} className="update-form" noValidate>
      <Problem>{error}</Problem>
      <Field as="select" label="Type" name="kind" error={fields.kind}>
        <option value="meal">Meal</option>
        <option value="nap">Nap</option>
        <option value="activity">Activity</option>
        <option value="note">Note</option>
      </Field>
      <Field label="What happened?" name="body" maxLength={500} error={fields.body} />
      <button className="primary" disabled={pending}>Post update</button>
    </form>
  );
}
