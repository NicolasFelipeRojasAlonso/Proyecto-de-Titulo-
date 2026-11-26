import type { BeneficioCartola, MovimientoCartola } from '../types'

export const cupoSalud = {
  anual: 150000,
  utilizado: 30000,
  disponible: 120000,
}

export const movimientosSalud: MovimientoCartola[] = [
  {
    fecha: '2026-03-18',
    tipo: 'Reembolso medicamentos',
    medio: 'Cheque 1042',
    monto: -18000,
    saldo: 132000,
  },
  {
    fecha: '2026-09-02',
    tipo: 'Reembolso consulta',
    medio: 'Transferencia 8891',
    monto: -12000,
    saldo: 120000,
  },
]

export const beneficiosCartola: BeneficioCartola[] = [
  { nombre: 'Escolaridad', periodo: '2026', estado: 'Pagada', monto: '$64.750', tono: 'agro' },
  { nombre: 'Vacaciones', periodo: '2026', estado: 'Sin movimiento', monto: '—', tono: 'neutral' },
  { nombre: 'Invierno', periodo: '2026', estado: 'Próximo', monto: 'Por programar', tono: 'naturaleza' },
  { nombre: 'Navidad', periodo: '2026', estado: 'Programado', monto: 'Por programar', tono: 'aire' },
]
