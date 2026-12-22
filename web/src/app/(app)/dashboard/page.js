import Link from 'next/link';
import { read } from '@/lib/server';
import { day, money } from '@/lib/format.mjs';

export const metadata = { title: 'Today' };

export default async function DashboardPage() {
  const data = await read('/dashboard');
  const present = data.classrooms.reduce((sum, room) => sum + room.present, 0);
  const enrolled = data.classrooms.reduce((sum, room) => sum + room.enrolled, 0);

  return (
    <>
      <h1>{present} of {enrolled} children are here</h1>

      <table className="sheet rooms">
        <thead>
          <tr><th scope="col">Classroom</th><th scope="col">Here now</th><th scope="col">Teachers</th><th scope="col">Seats taken</th></tr>
        </thead>
        <tbody>
          {data.classrooms.map((room) => {
            const short = room.teachers_needed - room.teachers;
            return (
              <tr key={room.id}>
                <th scope="row">{room.name}</th>
                <td>{room.present}</td>
                <td>
                  {room.teachers}
                  {short > 0
                    ? <strong className="alert-text"> {short} more needed</strong>
                    : <span className="quiet"> enough for {room.teachers * room.children_per_teacher}</span>}
                </td>
                <td>
                  <span className="seats" aria-hidden="true">
                    {Array.from({ length: room.capacity }, (_, seat) => <i key={seat} className={seat < room.enrolled ? 'taken' : undefined} />)}
                  </span>
                  {room.enrolled} of {room.capacity}
                </td>
              </tr>
            );
          })}
        </tbody>
      </table>

      <div className="columns">
        <section>
          <h2>Visits coming up</h2>
          {data.visits.length === 0 && <p className="quiet">No visits booked.</p>}
          <ul className="plain">
            {data.visits.map((visit) => (
              <li key={visit.id}><span><strong>{visit.child_name}</strong> with {visit.parent_name}</span> <span>{day(visit.visit_on)}</span></li>
            ))}
          </ul>
          <p><Link href="/admissions">{data.new_enquiries} new {data.new_enquiries === 1 ? 'enquiry' : 'enquiries'} to answer</Link></p>
        </section>
        <section>
          <h2>Fees</h2>
          <ul className="plain">
            <li><span>Collected this month</span> <strong>{money(data.collected_paise)}</strong></li>
            <li><span>Still owed</span> <strong>{money(data.owed_paise)}</strong></li>
            <li><span>Of that, overdue</span> <strong>{money(data.overdue_paise)}</strong></li>
          </ul>
          <p><Link href="/billing">Open billing</Link></p>
        </section>
      </div>
    </>
  );
}
