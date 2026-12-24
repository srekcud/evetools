import { parse } from '@vue/compiler-sfc'
import type { ElementNode, TemplateChildNode, DirectiveNode, AttributeNode } from '@vue/compiler-core'

const sources = import.meta.glob<string>('/src/**/*.vue', { query: '?raw', import: 'default', eager: true })

const NON_INTERACTIVE_TAGS = new Set(['tr', 'td', 'th', 'div', 'span', 'li', 'p', 'section', 'article'])
const NATIVE_CONTROL_TAGS = new Set(['button', 'a', 'router-link', 'routerlink', 'input', 'select', 'textarea'])
const PARSE_ALL_COMPONENTS_TIMEOUT_MS = 60_000
const KEY_EVENTS = new Set(['keydown', 'keyup', 'keypress'])
const ELEMENT_NODE_TYPE = 1
const ATTRIBUTE_PROP_TYPE = 6
const DIRECTIVE_PROP_TYPE = 7

function isElement(node: TemplateChildNode): node is ElementNode {
  return node.type === ELEMENT_NODE_TYPE
}

function directives(element: ElementNode): DirectiveNode[] {
  return element.props.filter((prop): prop is DirectiveNode => prop.type === DIRECTIVE_PROP_TYPE)
}

function attributes(element: ElementNode): AttributeNode[] {
  return element.props.filter((prop): prop is AttributeNode => prop.type === ATTRIBUTE_PROP_TYPE)
}

function listenerNames(element: ElementNode): string[] {
  return directives(element)
    .filter(directive => directive.name === 'on' && directive.arg !== undefined && 'content' in directive.arg)
    .map(directive => (directive.arg as { content: string }).content)
}

function hasClickHandler(element: ElementNode): boolean {
  return directives(element).some(directive =>
    directive.name === 'on'
    && directive.arg !== undefined
    && 'content' in directive.arg
    && directive.arg.content === 'click'
    && directive.exp !== undefined
    && 'content' in directive.exp
    && directive.exp.content.trim() !== '',
  )
}

function hasRole(element: ElementNode): boolean {
  return attributes(element).some(attribute => attribute.name === 'role')
    || directives(element).some(directive => directive.name === 'bind' && directive.arg !== undefined && 'content' in directive.arg && directive.arg.content === 'role')
}

function containsNativeControl(element: ElementNode): boolean {
  return element.children.some(child => isElement(child) && (NATIVE_CONTROL_TAGS.has(child.tag.toLowerCase()) || containsNativeControl(child)))
}

function unreachable(element: ElementNode): boolean {
  return NON_INTERACTIVE_TAGS.has(element.tag)
    && hasClickHandler(element)
    && !hasRole(element)
    && !listenerNames(element).some(name => KEY_EVENTS.has(name))
    && !containsNativeControl(element)
}

function violationsIn(nodes: TemplateChildNode[], path: string): string[] {
  return nodes.filter(isElement).flatMap(element => [
    ...(unreachable(element) ? [`${path}:${element.loc.start.line} <${element.tag}>`] : []),
    ...violationsIn(element.children, path),
  ])
}

describe('clickable elements are reachable with the keyboard', () => {
  it('reads the components of the application', () => {
    expect(Object.keys(sources).length).toBeGreaterThan(100)
  })

  it('has no row, cell or block with a click handler that holds no button, link, input, role or key listener', () => {
    const violations = Object.entries(sources).flatMap(([path, source]) => {
      const template = parse(source).descriptor.template
      return template === null ? [] : violationsIn(template.ast?.children ?? [], path)
    })

    expect(violations).toEqual([])
  }, PARSE_ALL_COMPONENTS_TIMEOUT_MS)
})
