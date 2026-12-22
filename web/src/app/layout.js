import '@fontsource-variable/baloo-2';
import '@fontsource/mukta/400.css';
import '@fontsource/mukta/600.css';
import './globals.css';

export const metadata = {
  title: { default: 'SproutDesk', template: '%s | SproutDesk' },
  description: 'Admissions, attendance, safe pickup and fees for preschools and daycares.',
};

export default function RootLayout({ children }) {
  return (
    <html lang="en-IN">
      <body>{children}</body>
    </html>
  );
}
