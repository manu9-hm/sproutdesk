import Link from 'next/link';
import { currentUser, read } from '@/lib/server';
import { time } from '@/lib/format.mjs';

export const metadata = { title: 'Children' };

export default async function ChildrenPage() {
  const [user, children] = await Promise.all([currentUser(), read('/children')]);
  const isParent = user.role === 'parent';

  return (
    <>
      <h1>{isParent ? 'My children' : 'Children'}</h1>
      {children.length === 0 && <p>{isParent ? 'No enrolled children on this account. Call the centre if that looks wrong.' : 'No children enrolled yet.'}</p>}
      {children.length > 0 && (
        <ul className="sheet">
          {children.map((child) => (
            <li key={child.id}>
              {child.checked_in_at && <span className={`mark mark-${child.checked_out_at ? 'gone' : 'in'}`} aria-hidden="true">P</span>}
              <div className="row-main">
                <Link href={`/children/${child.id}`}>{child.name}</Link>
                {child.allergies && <span className="allergy">Allergy: {child.allergies}</span>}
                <p className="quiet">{child.classroom}{!isParent && `, parent ${child.parent}`}</p>
              </div>
              <span className="quiet">
                {child.checked_out_at ? `Left at ${time(child.checked_out_at)}` : child.checked_in_at ? `Here since ${time(child.checked_in_at)}` : 'Not here today'}
              </span>
            </li>
          ))}
        </ul>
      )}
    </>
  );
}
