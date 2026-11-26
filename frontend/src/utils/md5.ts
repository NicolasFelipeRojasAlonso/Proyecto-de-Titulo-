import { md5 } from 'js-md5'

/** MD5 en hex (compatible con PHP md5) para nombres de campo documento_* */
export function md5Hex(input: string): string {
  return md5(input)
}