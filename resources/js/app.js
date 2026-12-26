import { interceptWithInlineConfirm } from './inline-dialog.js';
import './repairs.js';
import './partners.js';
import './sms-templates.js';
import './sms.js';
import './branding.js';
import './cheques.js';
import './expiry.js';
import './expense-category.js';
import './register.js';
import {
  createIcons,
  ShoppingBasket,
  Store,
  ShoppingCart,
  LayoutDashboard,
  ScanLine,
  Camera,
  SwitchCamera,
  Flashlight,
  ReceiptText,
  PackageOpen,
  Wallet,
  Package,
  Tags,
  Ruler,
  Scale,
  Truck,
  Contact,
  CircleDollarSign,
  ChartNoAxesCombined,
  Users,
  User,
  Lock,
  PackagePlus,
  FileText,
  ShieldCheck,
  Settings2,
  PanelLeft,
  ChevronRight,
  ArrowRight,
  Bell,
  ChevronDown,
  CircleCheck,
  X,
  CircleAlert,
  ArrowLeft,
  Plus,
  Search,
  Eye,
  Pencil,
  Trash2,
  FolderOpen,
  ArrowUpRight,
  Boxes,
  Check,
  Building2,
  Printer,
  SlidersHorizontal,
  Percent,
  CreditCard,
  TrendingUp,
  ShoppingBag,
  Ban,
  History,
  Banknote,
  QrCode,
  Landmark,
  Info,
  SearchX,
  Download,
  Menu,
  UsersRound,
  UserPlus,
  Calendar,
  CalendarCheck,
  CalendarDays,
  BriefcaseBusiness,
  BookOpen,
  Maximize,
  MousePointer2,
  Calculator,
  Barcode,
  ScanBarcode,
  Send,
  Link,
  Smartphone,
  Wrench,
  Zap,
  Copy,
  CircleX,
  ListChecks,
  Paperclip,
  Phone,
  Mail,
  MapPin,
  Hash,
  ClipboardCheck,
  Upload,
  Minus,
  Key,
  RefreshCw,
  ShieldAlert,
  Save,
  ExternalLink,
  Monitor,
  Touchpad,
  BatteryCharging,
  Volume2,
  Clock,
  Power,
  Mic,
  Wifi,
  Radio,
  Bluetooth,
} from 'lucide';
const icons = {
  Receipt: ReceiptText,
  AlertCircle: CircleAlert,
  CheckCircle: CircleCheck,
  Smartphone,
  Wrench,
  Zap,
  Copy,
  CircleX,
  ListChecks,
  Paperclip,
  Phone,
  Mail,
  MapPin,
  Hash,
  ClipboardCheck,
  Upload,
  Minus,
  Key,
  RefreshCw,
  ShieldAlert,
  Save,
  ExternalLink,
  Monitor,
  Touchpad,
  BatteryCharging,
  Volume2,
  Clock,
  Power,
  Mic,
  Wifi,
  Radio,
  Bluetooth,
  ShoppingBasket,
  Store,
  ShoppingCart,
  LayoutDashboard,
  ScanLine,
  Camera,
  SwitchCamera,
  Flashlight,
  ReceiptText,
  PackageOpen,
  Wallet,
  Package,
  Tags,
  Ruler,
  Scale,
  Truck,
  Contact,
  CircleDollarSign,
  ChartNoAxesCombined,
  Users,
  User,
  Lock,
  PackagePlus,
  FileText,
  ShieldCheck,
  Settings2,
  PanelLeft,
  ChevronRight,
  ArrowRight,
  Bell,
  ChevronDown,
  CircleCheck,
  X,
  CircleAlert,
  ArrowLeft,
  Plus,
  Search,
  Eye,
  Pencil,
  Trash2,
  FolderOpen,
  ArrowUpRight,
  Boxes,
  Check,
  Building2,
  Printer,
  SlidersHorizontal,
  Percent,
  CreditCard,
  TrendingUp,
  ShoppingBag,
  Ban,
  History,
  Banknote,
  QrCode,
  Landmark,
  Info,
  SearchX,
  Download,
  Menu,
  UsersRound,
  UserPlus,
  Calendar,
  CalendarCheck,
  CalendarDays,
  BriefcaseBusiness,
  BookOpen,
  Maximize,
  MousePointer2,
  Calculator,
  Barcode,
  ScanBarcode,
  Send,
  Link,
};
window.refreshIcons = () => createIcons({ icons });
window.refreshIcons();
const sidebar = document.getElementById('sidebar'),
  overlay = document.getElementById('nav-overlay'),
  toggle = document.getElementById('nav-toggle');
const posWorkspace = document.body.classList.contains('pos-workspace');
if (!posWorkspace && localStorage.getItem('twinsofte-nav') === 'collapsed')
  document.body.classList.add('nav-collapsed');
const closeNav = () => {
  sidebar?.classList.remove('mobile-open');
  overlay?.classList.remove('visible');
  toggle?.setAttribute('aria-expanded', 'false');
};
toggle?.addEventListener('click', () => {
  if (posWorkspace || innerWidth <= 1024) {
    const open = sidebar.classList.toggle('mobile-open');
    overlay.classList.toggle('visible', open);
    toggle.setAttribute('aria-expanded', String(open));
  } else {
    const collapsed = document.body.classList.toggle('nav-collapsed');
    localStorage.setItem('twinsofte-nav', collapsed ? 'collapsed' : 'expanded');
    toggle.setAttribute('aria-expanded', String(!collapsed));
  }
});
overlay?.addEventListener('click', closeNav);
document.addEventListener('keydown', (e) => {
  if (e.key === 'Escape') closeNav();
});
document.addEventListener('click', (e) => {
  const dismiss = e.target.closest('[data-dismiss]');
  dismiss?.closest('.notice')?.remove();
});
document.addEventListener('submit', (e) => {
  if (e.defaultPrevented) return;
  const form = e.target;
  if (form.dataset.confirm) {
    const isDanger = /delete|remove|cancel|void|deactivate/i.test(form.dataset.confirm);
    if (interceptWithInlineConfirm(form, e, { message: form.dataset.confirm, danger: isDanger })) {
      return;
    }
  }
  const button = e.submitter;
  if (button && !e.defaultPrevented) {
    setTimeout(() => {
      button.disabled = true;
      button.dataset.originalText = button.textContent;
      button.textContent = 'Saving…';
    }, 0);
  }
});

// Opening a group from the desktop icon rail reveals its sublinks.
document.querySelectorAll('.nav-group > summary').forEach((summary) => {
  summary.addEventListener('click', () => {
    if (document.body.classList.contains('nav-collapsed') && innerWidth > 1024 && !posWorkspace) {
      document.body.classList.remove('nav-collapsed');
      localStorage.setItem('twinsofte-nav', 'expanded');
      toggle?.setAttribute('aria-expanded', 'true');
    }
  });
});

// Preserve sidebar scroll position
const navLinks = document.querySelector('.nav-links');
if (navLinks) {
  const savedScroll = sessionStorage.getItem('twinsofte-nav-scroll');
  if (savedScroll) {
    navLinks.scrollTop = parseInt(savedScroll, 10);
  }
  navLinks.addEventListener(
    'scroll',
    () => {
      sessionStorage.setItem('twinsofte-nav-scroll', navLinks.scrollTop);
    },
    { passive: true },
  );
}

// Auto-select text in number inputs for easier overriding
document.addEventListener('focusin', (e) => {
  if (
    e.target.matches(
      'input[type="number"], input[inputmode="decimal"], input[type="text"][inputmode="decimal"]',
    )
  ) {
    setTimeout(() => {
      e.target.select();
    }, 0);
  }
});

// Prevent accidental number changes when scrolling with mouse/trackpad
document.addEventListener(
  'wheel',
  () => {
    if (document.activeElement && document.activeElement.type === 'number') {
      document.activeElement.blur();
    }
  },
  { passive: true },
);

import './module-editor.js';

import './returns.js';

import './no-receipt-returns.js';
import './documentation.js';

import './bill-language.js';
import './agents.js';
