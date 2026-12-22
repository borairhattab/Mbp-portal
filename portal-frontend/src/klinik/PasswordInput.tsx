import { useState, type InputHTMLAttributes } from 'react'
import { Eye, EyeOff } from 'lucide-react'

/** Lösenordsfält med ett öga som visar eller döljer det som skrivits (som standard dolt). Tar samma egenskaper som ett vanligt input. */
export function PasswordInput(props: Omit<InputHTMLAttributes<HTMLInputElement>, 'type'>) {
  const [show, setShow] = useState(false)
  return (
    <span className="kl-pw">
      <input {...props} type={show ? 'text' : 'password'} autoCapitalize="none" spellCheck={false} />
      <button type="button" className="kl-eye" aria-label={show ? 'Dölj lösenordet' : 'Visa lösenordet'} aria-pressed={show} onClick={() => setShow(v => !v)}>
        {show ? <EyeOff size={20} aria-hidden /> : <Eye size={20} aria-hidden />}
      </button>
    </span>
  )
}
