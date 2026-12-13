import {
  LayoutGrid, Receipt, Search, Bell, ChevronDown, ChevronRight, ChevronLeft,
  Check, Lock, Mail, User, Eye, EyeOff, Plus, MoreHorizontal, CreditCard,
  ShoppingCart, BookOpen, RefreshCw, Copy, Phone, MapPin, LogOut, Shield,
  ArrowLeft, ExternalLink, Flag, Clock, Edit2, X, Droplets, Send, TrendingUp,
  Settings, Package, Download, Info, AlertTriangle, CheckCircle2, Loader2,
  UserCheck, Archive, Trash2, RotateCcw, FileText, Printer, MessageSquare, PhoneCall,
  Camera, Flashlight, Menu as MenuLines,
} from 'lucide-react'

const ICONS = {
  grid:       LayoutGrid,
  receipt:    Receipt,
  search:     Search,
  bell:       Bell,
  chevDown:   ChevronDown,
  chevRight:  ChevronRight,
  chevLeft:   ChevronLeft,
  check:      Check,
  lock:       Lock,
  mail:       Mail,
  user:       User,
  eye:        Eye,
  eyeOff:     EyeOff,
  plus:       Plus,
  dots:       MoreHorizontal,
  menu:       MenuLines,
  card:       CreditCard,
  cart:       ShoppingCart,
  journal:    BookOpen,
  refund:     RefreshCw,
  copy:       Copy,
  phone:      Phone,
  pin:        MapPin,
  logout:     LogOut,
  shield:     Shield,
  arrowLeft:  ArrowLeft,
  external:   ExternalLink,
  flag:       Flag,
  clock:      Clock,
  edit:       Edit2,
  x:          X,
  drop:       Droplets,
  send:       Send,
  trend:      TrendingUp,
  settings:   Settings,
  package:    Package,
  download:   Download,
  info:       Info,
  alert:      AlertTriangle,
  checkCircle:CheckCircle2,
  loader:     Loader2,
  userCheck:  UserCheck,
  archive:    Archive,
  trash:      Trash2,
  reset:      RotateCcw,
  file:       FileText,
  printer:    Printer,
  sms:        MessageSquare,
  phoneCall:  PhoneCall,
  camera:     Camera,
  flashlight: Flashlight,
} as const

export type IconName = keyof typeof ICONS

interface Props {
  name: IconName
  size?: number
  stroke?: number
  style?: React.CSSProperties
  className?: string
}

export function Icon({ name, size = 18, stroke = 2, style, className }: Props) {
  const Comp = ICONS[name]
  if (!Comp) return null
  return <Comp size={size} strokeWidth={stroke} style={style} className={className} />
}
