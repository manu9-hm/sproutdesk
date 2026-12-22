export default function Problem({ children }) {
  return children ? <p className="problem" role="alert">{children}</p> : null;
}
