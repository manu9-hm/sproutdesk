import Link from 'next/link';

export default function NotFound() {
  return (
    <div className="narrow">
      <h1>Nothing here for you</h1>
      <p>This page does not exist, or your account cannot open it.</p>
      <p><Link href="/children">See children</Link></p>
    </div>
  );
}
