import { Component, ReactNode } from 'react'

interface State { error: Error | null }

export class ErrorBoundary extends Component<{ children: ReactNode }, State> {
  state: State = { error: null }

  static getDerivedStateFromError(error: Error): State {
    return { error }
  }

  render() {
    if (this.state.error) {
      return (
        <div style={{
          padding: 40, fontFamily: 'monospace', background: '#fff',
          minHeight: '100vh', color: '#1B2B2E',
        }}>
          <h2 style={{ color: '#B4362F', marginBottom: 16 }}>Fel i portalen</h2>
          <pre style={{
            background: '#f5f5f5', padding: 20, borderRadius: 8,
            fontSize: 13, overflow: 'auto', whiteSpace: 'pre-wrap',
          }}>
            {this.state.error.message}
            {'\n\n'}
            {this.state.error.stack}
          </pre>
        </div>
      )
    }
    return this.props.children
  }
}
