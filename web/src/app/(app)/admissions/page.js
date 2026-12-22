import AdmissionsBoard from '@/components/AdmissionsBoard';
import { read } from '@/lib/server';

export const metadata = { title: 'Admissions' };

export default async function AdmissionsPage() {
  const [enquiries, classrooms] = await Promise.all([read('/enquiries'), read('/classrooms')]);
  return (
    <>
      <h1>Admissions</h1>
      <AdmissionsBoard enquiries={enquiries} classrooms={classrooms} />
    </>
  );
}
