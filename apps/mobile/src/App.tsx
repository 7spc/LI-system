import React from 'react';
import { SafeAreaView, Text, StyleSheet } from 'react-native';
export default function App() {
  return <SafeAreaView style={styles.container}>
    <Text style={styles.heading}>LI SYSTEM</Text>
    <Text>Mobile foundation only. No login or patient data is available until the native authentication and API security review is complete.</Text>
  </SafeAreaView>;
}
const styles = StyleSheet.create({container:{flex:1,padding:24,justifyContent:'center'},heading:{fontSize:24,fontWeight:'bold',marginBottom:16}});
