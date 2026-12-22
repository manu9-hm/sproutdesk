'use client';

import { useState } from 'react';
import { useRouter } from 'next/navigation';
import { send } from '@/lib/client';
import Field from './Field';
import Problem from './Problem';

const DEMO = [['Admin', 'admin@sproutdesk.test'], ['Teacher', 'teacher@sproutdesk.test'], ['Parent', 'parent@sproutdesk.test']];

export default function LoginForm({ showDemo }) {
  const router = useRouter();
  const [values, setValues] = useState({ email: '', password: '' });
  const [state, setState] = useState({ pending: false, fields: {} });
  const change = (event) => setValues({ ...values, [event.target.name]: event.target.value });

  async function submit(event) {
    event.preventDefault();
    setState({ pending: true, fields: {} });
    const result = await send('POST', '/session', values);
    if (result.ok) {
      router.push(result.data.home);
      router.refresh();
    } else {
      setState({ pending: false, error: result.error, fields: result.fields });
    }
  }

  return (
    <form onSubmit={submit} noValidate>
      <h1>Sign in</h1>
      <Problem>{state.error}</Problem>
      <Field label="Email" name="email" type="email" autoComplete="username" value={values.email} onChange={change} error={state.fields.email} />
      <Field label="Password" name="password" type="password" autoComplete="current-password" value={values.password} onChange={change} error={state.fields.password} />
      <button className="primary" disabled={state.pending}>{state.pending ? 'Signing in' : 'Sign in'}</button>
      {showDemo && (
        <fieldset className="demo">
          <legend>Fill in a demo account</legend>
          {DEMO.map(([label, email]) => (
            <button key={email} type="button" onClick={() => setValues({ email, password: 'sprout-demo' })}>{label}</button>
          ))}
        </fieldset>
      )}
    </form>
  );
}
