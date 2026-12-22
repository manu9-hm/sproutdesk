'use client';

import { useRef } from 'react';
import { useAction } from '@/lib/client';
import Field from './Field';
import Problem from './Problem';

export default function PickupList({ childId, people, canEdit }) {
  const remove = useAction();
  const add = useAction();
  const form = useRef(null);

  function submit(event) {
    event.preventDefault();
    add.run('POST', `/children/${childId}/pickups`, Object.fromEntries(new FormData(event.currentTarget)), () => form.current?.reset());
  }

  return (
    <>
      <Problem>{remove.error}</Problem>
      <ul className="plain">
        {people.map((person) => (
          <li key={person.id}>
            <span><strong>{person.name}</strong>, {person.relation}<br /><a href={`tel:${person.phone}`}>{person.phone}</a></span>
            {canEdit && (
              <button type="button" disabled={remove.pending} aria-label={`Remove ${person.name}`}
                onClick={() => remove.run('DELETE', `/children/${childId}/pickups/${person.id}`)}>Remove</button>
            )}
          </li>
        ))}
      </ul>
      {canEdit && (
        <details>
          <summary>Add a person</summary>
          <form ref={form} onSubmit={submit} noValidate>
            <Problem>{add.error}</Problem>
            <Field label="Full name" name="name" error={add.fields.name} />
            <Field label="Relation to child" name="relation" error={add.fields.relation} />
            <Field label="Mobile number" name="phone" type="tel" error={add.fields.phone} />
            <button className="primary" disabled={add.pending}>Add person</button>
          </form>
        </details>
      )}
    </>
  );
}
