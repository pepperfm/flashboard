import type { Component } from 'vue'
import type { FormContainerLayoutShape, FormFieldLayoutShape } from '@/components/flashboard/forms/layout/resolveFormLayout'
import { formFieldRendererMap, type FormFieldRendererKey } from '@/components/flashboard/forms/renderers/FormFieldRendererMap'

type FormOptionValue = string | number | boolean

export type FormOptionShape = {
  label?: string
  url?: string
  value?: FormOptionValue
}

export type FormFieldShape = {
  accept?: string
  content_format?: 'html' | 'markdown' | 'json'
  existing_files?: Array<{ name?: string | null; path?: string | null; url?: string | null }>
  kind?: 'field'
  help?: string
  hint?: string
  input_type?: string
  key: string
  label?: string
  layout?: FormFieldLayoutShape
  max_date?: string
  max_files?: number
  max_items?: number
  max_size?: number
  min_date?: string
  mimes?: string[]
  mime_types?: string[]
  multiple?: boolean
  native?: boolean
  options?: FormOptionShape[] | Record<string, FormOptionValue>
  options_per_page?: number
  options_url?: string
  placeholder?: string
  preview?: boolean
  related_routes?: Record<string, unknown>
  renderer?: string
  required?: boolean
  selected_option?: FormOptionShape | null
  selected_options?: FormOptionShape[] | null
  store_files?: boolean
  type?: string
}

export type FormSectionShape = {
  kind: 'section'
  description?: string
  key: string
  label?: string
  layout?: FormContainerLayoutShape
  schema?: FormNodeShape[]
}

export type FormTabShape = {
  kind: 'tab'
  icon?: string
  key: string
  label?: string
  layout?: FormContainerLayoutShape
  schema?: FormNodeShape[]
}

export type FormTabsShape = {
  kind: 'tabs'
  key: string
  label?: string
  tabs?: FormTabShape[]
}

export type FormNodeShape = FormFieldShape | FormSectionShape | FormTabShape | FormTabsShape

export function formNodeFieldLayout(node: FormNodeShape): FormFieldLayoutShape | undefined {
  // Group containers have their own layout; only fields carry column spans.
  if (node.kind === 'section' || node.kind === 'tab' || node.kind === 'tabs') {
    return undefined
  }

  return node.layout
}

const DEFAULT_FORM_FIELD_RENDERER: FormFieldRendererKey = 'input'

function isSystemIdField(field: FormFieldShape): boolean {
  return field.key === 'id'
}

function isFormFieldRendererKey(value: string): value is FormFieldRendererKey {
  return value in formFieldRendererMap
}

function fallbackRendererForType(type?: string): FormFieldRendererKey {
  if (type === 'date') {
    return 'date'
  }

  if (type === 'file') {
    return 'file_upload'
  }

  if (type === 'rich_text') {
    return 'rich_text'
  }

  if (type === 'belongs_to') {
    return 'relation_select'
  }

  if (type === 'belongs_to_many') {
    return 'relation_multi_select'
  }

  if (type === 'select') {
    return 'select'
  }

  if (type === 'checkbox') {
    return 'checkbox'
  }

  if (type === 'textarea') {
    return 'textarea'
  }

  if (type === 'toggle') {
    return 'switch'
  }

  return DEFAULT_FORM_FIELD_RENDERER
}

export function resolveFormFieldRendererKey(field: FormFieldShape): FormFieldRendererKey {
  if (isSystemIdField(field)) {
    return DEFAULT_FORM_FIELD_RENDERER
  }

  if (typeof field.renderer === 'string' && isFormFieldRendererKey(field.renderer)) {
    return field.renderer
  }

  if (field.renderer && import.meta.env.DEV) {
    throw new Error(`Unknown Flashboard form field renderer [${field.renderer}] for field [${field.key}].`)
  }

  return fallbackRendererForType(field.type)
}

export function resolveFormFieldRenderer(field: FormFieldShape): Component {
  return formFieldRendererMap[resolveFormFieldRendererKey(field)]
}

export function isInlineBooleanFieldRenderer(field: FormFieldShape): boolean {
  return ['checkbox', 'switch'].includes(resolveFormFieldRendererKey(field))
}

export function normalizeSelectItems(field: FormFieldShape): FormOptionShape[] {
  const options = field.options ?? []

  if (Array.isArray(options)) {
    return options
  }

  return Object.entries(options).map(([value, label]) => ({
    label: String(label),
    value,
  }))
}

export function resolveFormFieldRendererProps(field: FormFieldShape): Record<string, unknown> {
  const placeholder = field.placeholder ?? field.label ?? field.key
  const renderer = resolveFormFieldRendererKey(field)

  if (renderer === 'select') {
    return {
      items: normalizeSelectItems(field),
      name: field.key,
      placeholder,
      required: field.required,
    }
  }

  if (renderer === 'relation_select') {
    return {
      name: field.key,
      optionsPerPage: field.options_per_page,
      optionsUrl: field.options_url,
      placeholder,
      relatedRoutes: field.related_routes,
      required: field.required,
      selectedOption: field.selected_option ?? null,
    }
  }

  if (renderer === 'relation_multi_select') {
    return {
      maxItems: field.max_items,
      name: field.key,
      optionsPerPage: field.options_per_page,
      optionsUrl: field.options_url,
      placeholder,
      relatedRoutes: field.related_routes,
      required: field.required,
      selectedOptions: field.selected_options ?? [],
    }
  }

  if (renderer === 'checkbox' || renderer === 'switch') {
    return {
      description: field.help ?? field.hint,
      label: field.label ?? field.key,
      name: field.key,
      required: field.required,
    }
  }

  if (renderer === 'date') {
    return {
      maxDate: field.max_date,
      minDate: field.min_date,
      name: field.key,
      native: field.native,
      placeholder,
      required: field.required,
    }
  }

  if (renderer === 'file_upload') {
    return {
      accept: field.accept,
      existingFiles: field.existing_files ?? [],
      multiple: field.multiple,
      name: field.key,
      preview: field.preview,
      required: field.required,
    }
  }

  if (renderer === 'rich_text') {
    return {
      contentFormat: field.content_format ?? 'html',
      name: field.key,
      placeholder,
      required: field.required,
    }
  }

  if (renderer === 'textarea') {
    return {
      autoresize: true,
      name: field.key,
      placeholder,
      required: field.required,
      rows: 4,
    }
  }

  return {
    name: field.key,
    placeholder,
    readonly: isSystemIdField(field),
    required: field.required,
    type: field.input_type ?? 'text',
  }
}
