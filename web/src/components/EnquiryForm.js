'use client';

import { useState } from 'react';
import { send } from '@/lib/client';
import Field from './Field';
import Problem from './Problem';

export default function EnquiryForm() {
  const [state, setState] = useState({ status: 'idle', fields: {} });

  async function submit(event) {
    event.preventDefault();
    const values = Object.fromEntries(new FormData(event.currentTarget));
    setState({ status: 'sending', fields: {} });
    const result = await send('POST', '/api/enquiries', values);
    setState(result.ok ? { status: 'sent' } : { status: 'idle', error: result.error, fields: result.fields });
  }

  if (state.status === 'sent') {
    return (
      <div className="form-sent" role="status">
        <h2>We have your enquiry</h2>
        <p>Someone from the centre will call you within one working day to fix a visit.</p>
      </div>
    );
  }

  const { fields } = state;
  return (
    <form onSubmit={submit} noValidate>
      <h2>Ask for a visit</h2>
      <Problem>{state.error}</Problem>
      <div className="pair">
        <Field label="Child's name" name="child_name" error={fields.child_name} />
        <Field label="Date of birth" name="dob" type="date" error={fields.dob} />
      </div>
      <Field label="Your name" name="parent_name" autoComplete="name" error={fields.parent_name} />
      <div className="pair">
        <Field label="Email" name="email" type="email" autoComplete="email" error={fields.email} />
        <Field label="Mobile number" name="phone" type="tel" autoComplete="tel" error={fields.phone} />
      </div>
      <Field label="Anything we should know? (optional)" name="message" as="textarea" rows={3} error={fields.message} />
      <div className="honeypot" aria-hidden="true">
        <label>Website <input name="website" tabIndex={-1} autoComplete="off" /></label>
      </div>
      <button className="primary" disabled={state.status === 'sending'}>
        {state.status === 'sending' ? 'Sending' : 'Send enquiry'}
      </button>
    </form>
  );
}
