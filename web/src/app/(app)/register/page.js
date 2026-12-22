import RegisterSheet from '@/components/RegisterSheet';
import { read } from '@/lib/server';
import { day, isDate } from '@/lib/format.mjs';

export const metadata = { title: 'Register' };

export default async function RegisterPage({ searchParams }) {
  const { date } = await searchParams;
  const register = await read(`/register${isDate(date) ? `?date=${date}` : ''}`);
  const rooms = Object.groupBy(register.children, (child) => child.classroom);

  return (
    <>
      <div className="page-head">
        <h1>{day(register.day, { weekday: 'long', day: 'numeric', month: 'long' })}</h1>
        <form className="date-form">
          <label htmlFor="date">Another day</label>
          <input id="date" type="date" name="date" defaultValue={register.day} max={register.today} key={register.day} />
          <button>Show</button>
        </form>
      </div>
      {register.children.length === 0 && <p>No children were enrolled on this day.</p>}
      {Object.entries(rooms).map(([room, children]) => (
        <section key={room}>
          <h2>{room} <span className="count">{children.filter((c) => c.checked_in_at).length} of {children.length} came</span></h2>
          <RegisterSheet rows={children} isToday={register.day === register.today} />
        </section>
      ))}
    </>
  );
}
