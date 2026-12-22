'use client';

import { useState } from 'react';
import { useAction } from '@/lib/client';
import Problem from './Problem';

export default function WithdrawButton({ childId, name }) {
  const { run, pending, error } = useAction();
  const [sure, setSure] = useState(false);

  if (!sure) return <button type="button" onClick={() => setSure(true)}>Withdraw child</button>;
  return (
    <div>
      <Problem>{error}</Problem>
      <p>{name} will leave the register and the seat will open up. Past attendance and invoices are kept.</p>
      <div className="actions">
        <button type="button" className="danger" disabled={pending} onClick={() => run('POST', `/children/${childId}/withdraw`)}>Withdraw {name}</button>
        <button type="button" onClick={() => setSure(false)}>Cancel</button>
      </div>
    </div>
  );
}
