import { defineAsyncComponent, type Component } from 'vue'
import FBCheckbox from '@/components/flashboard/forms/fields/FBCheckbox.vue'
import FBDateInput from '@/components/flashboard/forms/fields/FBDateInput.vue'
import FBFileUpload from '@/components/flashboard/forms/fields/FBFileUpload.vue'
import FBInput from '@/components/flashboard/forms/fields/FBInput.vue'
import FBRelationMultiSelect from '@/components/flashboard/forms/fields/FBRelationMultiSelect.vue'
import FBRelationSelect from '@/components/flashboard/forms/fields/FBRelationSelect.vue'
import FBSelect from '@/components/flashboard/forms/fields/FBSelect.vue'
import FBSwitch from '@/components/flashboard/forms/fields/FBSwitch.vue'
import FBTextarea from '@/components/flashboard/forms/fields/FBTextarea.vue'

const FBRichText = defineAsyncComponent(() => import('@/components/flashboard/forms/fields/FBRichText.vue'))

export const formFieldRendererMap = {
  checkbox: FBCheckbox,
  date: FBDateInput,
  file_upload: FBFileUpload,
  input: FBInput,
  relation_multi_select: FBRelationMultiSelect,
  relation_select: FBRelationSelect,
  rich_text: FBRichText,
  select: FBSelect,
  switch: FBSwitch,
  textarea: FBTextarea,
} satisfies Record<string, Component>

export type FormFieldRendererKey = keyof typeof formFieldRendererMap
