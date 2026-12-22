import Link from 'next/link';
import EnquiryForm from '@/components/EnquiryForm';

export default function Home() {
  return (
    <div className="public">
      <header>
        <p className="brand">Marigold House</p>
        <Link href="/login">Sign in</Link>
      </header>
      <main>
        <section className="intro">
          <h1>Drop-off, lunch, nap, pickup. You will know about all of it.</h1>
          <p>
            Marigold House is a preschool and daycare for children from 6 months to 6 years. Teachers write down the day as it
            happens, and you can read it from work.
          </p>
          <ul className="day-page" aria-label="A sample day">
            <li><span>9:05 am</span> Checked in by Neha</li>
            <li><span>12:20 pm</span> Finished all the dal khichdi</li>
            <li><span>12:40 pm</span> Asleep until 2:05</li>
            <li><span>5:30 pm</span> Collected by Usha, grandmother</li>
          </ul>
          <p>Your child leaves only with someone on the pickup list you control.</p>
          <p className="quiet">Open Monday to Friday, 9 am to 6:30 pm. This is a demo centre for the SproutDesk project.</p>
        </section>
        <section className="enquiry"><EnquiryForm /></section>
      </main>
    </div>
  );
}
