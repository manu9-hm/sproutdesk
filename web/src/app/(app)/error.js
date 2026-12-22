'use client';

export default function ErrorPage({ reset }) {
  return (
    <div className="narrow">
      <h1>This page did not load</h1>
      <p>The server did not answer properly. Your saved data is not affected.</p>
      <button type="button" className="primary" onClick={reset}>Try again</button>
    </div>
  );
}
