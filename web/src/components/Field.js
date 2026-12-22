import { useId } from 'react';

/** A labelled input, select or textarea with its error message wired up for screen readers. */
export default function Field({ label, error, hint, as: Control = 'input', children, ...props }) {
  const id = useId();
  const note = error ?? hint;
  return (
    <div className="field">
      <label htmlFor={id}>{label}</label>
      <Control id={id} aria-invalid={error ? true : undefined} aria-describedby={note ? `${id}-note` : undefined} {...props}>
        {children}
      </Control>
      {note && <p id={`${id}-note`} className={error ? 'field-error' : 'field-hint'}>{note}</p>}
    </div>
  );
}
